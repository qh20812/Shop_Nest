<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShippingStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\ExchangeRateService;
use App\Services\OrderStatusService;
use App\Services\RefundService;
use App\Services\ShipmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class OrderController extends Controller
{
    public function __construct(
        private RefundService $refundService,
        private ShipmentService $shipmentService,
        private OrderStatusService $statusService,
    ) {}

    /**
     * Display a paginated list of all orders with filtering capabilities.
     */
    public function index(Request $request): Response
    {
        $query = Order::with(['customer:id,first_name,last_name,email'])
            ->select([
                'order_id',
                'customer_id',
                'order_number',
                'total_amount',
                'status',
                'payment_status',
                'created_at',
            ]);

        // Apply filters
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        if ($request->filled('from_date')) {
            $query->whereDate('created_at', '>=', $request->from_date);
        }

        if ($request->filled('to_date')) {
            $query->whereDate('created_at', '<=', $request->to_date);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($search) {
                        $customerQuery->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $baseCurrency = strtoupper(config('services.exchange_rate.base_currency', 'USD'));
        $defaultCurrency = App::getLocale() === 'vi' ? 'VND' : $baseCurrency;
        $activeCurrency = strtoupper((string) $request->session()->get('currency', $defaultCurrency));
        $conversionRate = $activeCurrency === $baseCurrency
            ? 1.0
            : max(ExchangeRateService::getRate($baseCurrency, $activeCurrency), 0.0000001);

        $orders = $query->orderBy('created_at', 'desc')->paginate(15);

        $orders = $orders->through(function (Order $order) use ($conversionRate, $activeCurrency) {
            $payload = $order->toArray();

            $baseAmount = (float) ($order->total_amount_base ?? $order->total_amount ?? 0);
            $payload['total_amount_base'] = round($baseAmount, 2);
            $payload['total_amount'] = round($baseAmount * $conversionRate, 2);
            $payload['currency'] = $activeCurrency;

            if (isset($payload['customer']) && is_array($payload['customer'])) {
                $payload['customer'] = array_filter([
                    'first_name' => $order->customer?->first_name,
                    'last_name' => $order->customer?->last_name,
                    'email' => $order->customer?->email,
                ], static fn ($value) => $value !== null);
            }

            $payload['created_at'] = $order->created_at?->toISOString();

            return $payload;
        });

        // Calculate summary statistics for ALL orders (not just current page)
        $pendingCount = Order::where('status', 'pending_confirmation')->count();
        $completedCount = Order::whereIn('status', ['completed', 'delivered'])->count();
        $cancelledCount = Order::whereIn('status', ['cancelled', 'returned'])->count();
        $totalCount = Order::count();

        // Get filter options for the frontend
        $statusOptions = [
            'pending_confirmation' => 'Pending Confirmation',
            'processing' => 'Processing',
            'pending_assignment' => 'Awaiting carrier pickup',
            'assigned_to_shipper' => 'Handed to carrier',
            'delivering' => 'Delivering',
            'delivered' => 'Delivered',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
            'returned' => 'Returned',
        ];

        $paymentStatusOptions = [
            'unpaid' => 'Unpaid',
            'paid' => 'Paid',
            'failed' => 'Failed',
            'refunded' => 'Refunded',
        ];

        return Inertia::render('Admin/Orders/Index', [
            'orders' => $orders,
            'filters' => $request->only(['status', 'payment_status', 'from_date', 'to_date', 'search']),
            'statusOptions' => $statusOptions,
            'paymentStatusOptions' => $paymentStatusOptions,
            'orderSummary' => [
                'totalCount' => $totalCount,
                'pendingCount' => $pendingCount,
                'completedCount' => $completedCount,
                'cancelledCount' => $cancelledCount,
            ],
            'currencyCode' => $activeCurrency,
            'conversionRate' => $conversionRate,
        ]);
    }

    /**
     * Display detailed view of a single order with all related data.
     */
    public function show(Order $order): Response
    {
        $order->load([
            'customer:id,first_name,last_name,email,phone_number',
            'shippingAddress:id,user_id,full_name,phone_number,street_address,ward_id,district_id,province_id,country_id,postal_code',
            'shippingAddress.ward:id,name',
            'shippingAddress.district:id,name',
            'shippingAddress.province:id,name',
            'shippingAddress.country:id,name',
            'items.variant:variant_id,product_id,variant_name,sku,price,option_values,image_id',
            'items.variant.product:product_id,name',
            'items.variant.product.images:image_id,product_id,image_url,is_primary,display_order',
            'promotions:promotion_id,name,type,value',
            'shippingDetail',
            'statusEvents.actor:id,first_name,last_name',
        ]);

        if ($order->shippingAddress) {
            $order->shippingAddress->append('full_address');
        }

        $orderSummary = [
            'subtotal' => $order->sub_total,
            'shipping_fee' => $order->shipping_fee,
            'discount_amount' => $order->discount_amount,
            'total_amount' => $order->total_amount,
            'paid_amount' => $this->refundService->paidAmount($order),
            'refunded_amount' => $this->refundService->refundedAmount($order),
        ];

        return Inertia::render('Admin/Orders/Show', [
            'order' => $order,
            'shipping_address' => $order->shippingAddress ? [
                'name' => $order->shippingAddress->full_name,
                'phone' => $order->shippingAddress->phone_number,
                'full_address' => $order->shippingAddress->full_address,
                'postal_code' => $order->shippingAddress->postal_code,
            ] : null,
            'orderSummary' => $orderSummary,
            'shipping' => $this->shipmentService->tracking($order),
            'providers' => collect($this->shipmentService->providers())
                ->map(fn (array $provider) => $provider['label'])
                ->all(),
            'canHandover' => $this->shipmentService->canHandover($order),
            'canConfirmCod' => in_array((string) $order->payment_method, ['1', 'cod'], true)
                && $order->payment_status !== PaymentStatus::PAID
                && in_array($order->status, [OrderStatus::DELIVERING, OrderStatus::DELIVERED], true),
            'allowedStatuses' => array_map(
                fn (OrderStatus $status) => ['value' => $status->value, 'label' => $this->statusService->label($status)],
                $this->statusService->allowedTransitions($order->status),
            ),
        ]);
    }

    public function handoverShipment(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'shipping_provider' => ['required', 'string', Rule::in(array_keys($this->shipmentService->providers()))],
            'provider_name' => ['nullable', 'required_if:shipping_provider,other', 'string', 'max:100'],
            'tracking_number' => ['required', 'string', 'max:100'],
        ]);

        try {
            $this->shipmentService->handover(
                $order,
                $data['shipping_provider'],
                $data['provider_name'] ?? null,
                $data['tracking_number'],
                $request->user(),
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors([$this->shipmentErrorField($data) => $exception->getMessage()]);
        }

        return back()->with('success', 'Đã bàn giao đơn hàng cho đơn vị vận chuyển.');
    }

    public function updateTracking(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'shipping_provider' => ['required', 'string', Rule::in(array_keys($this->shipmentService->providers()))],
            'provider_name' => ['nullable', 'required_if:shipping_provider,other', 'string', 'max:100'],
            'tracking_number' => ['required', 'string', 'max:100'],
        ]);

        try {
            $this->shipmentService->updateTracking(
                $order,
                $data['shipping_provider'],
                $data['provider_name'] ?? null,
                $data['tracking_number'],
                $request->user(),
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors([$this->shipmentErrorField($data) => $exception->getMessage()]);
        }

        return back()->with('success', 'Đã cập nhật mã vận đơn.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function shipmentErrorField(array $data): string
    {
        if (($data['shipping_provider'] ?? null) === 'other' && trim((string) ($data['provider_name'] ?? '')) === '') {
            return 'provider_name';
        }

        return 'tracking_number';
    }

    public function updateShipment(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(ShippingStatus::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->shipmentService->updateStatus($order, ShippingStatus::from($data['status']), $request->user(), $data['note'] ?? null);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['status' => $exception->getMessage()]);
        }

        return back()->with('success', 'Cập nhật trạng thái vận chuyển thành công.');
    }

    public function confirmCod(Request $request, Order $order): RedirectResponse
    {
        try {
            $this->shipmentService->confirmCodCollected($order, $request->user());
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        return back()->with('success', 'Đã ghi nhận thanh toán COD.');
    }

    /**
     * Process a refund for an order.
     */
    public function createRefund(Request $request, Order $order): RedirectResponse
    {
        $available = $this->refundService->available($order);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', "max:{$available}"],
            'reason' => ['required', 'string', 'max:500'],
            'manual' => ['nullable', 'boolean'],
        ]);

        $result = $this->refundService->refund(
            $order,
            (float) $data['amount'],
            $data['reason'],
            $request->user(),
            (bool) ($data['manual'] ?? false),
        );

        if (in_array($result['status'], ['failed', 'manual_required'], true)) {
            return back()->withErrors(['amount' => $result['message']]);
        }

        return back()->with('success', $result['message']);
    }
}
