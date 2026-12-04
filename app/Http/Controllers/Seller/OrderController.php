<?php

namespace App\Http\Controllers\Seller;

use App\Enums\OrderStatus;
use App\Enums\ShippingStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderStatusService;
use App\Services\ShipmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class OrderController extends Controller
{
    public function __construct(
        private OrderStatusService $statusService,
        private ShipmentService $shipmentService,
    ) {}

    private function authorizeSellerAccess(Order $order): void
    {
        $isSellerOrder = $order->items()
            ->whereHas('variant.product', function ($query) {
                $query->where('seller_id', Auth::id());
            })->exists();

        if (! $isSellerOrder) {
            abort(403, 'Bạn không có quyền truy cập đơn hàng này.');
        }
    }

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string'],
        ]);

        $query = Order::whereHas('items.variant.product', function ($query) {
            $query->where('seller_id', Auth::id());
        })->with('customer');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($query) use ($search) {
                $query->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($customer) use ($search) {
                        $customer->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    });
            });
        }

        if (! empty($filters['status']) && in_array($filters['status'], OrderStatus::values(), true)) {
            $query->where('status', $filters['status']);
        }

        return Inertia::render('Seller/Orders/Index', [
            'orders' => $query->latest()->paginate(15)->withQueryString(),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? '',
            ],
        ]);
    }

    public function show(Order $order): Response
    {
        $this->authorizeSellerAccess($order);

        $order->load([
            'customer',
            'shippingAddress.ward',
            'shippingAddress.district',
            'shippingAddress.province',
            'shippingAddress.country',
            'items.variant.product',
            'shippingDetail',
            'statusEvents',
        ]);

        return Inertia::render('Seller/Orders/Show', [
            'order' => $order,
            'shipping_address' => $order->shippingAddress ? [
                'name' => $order->shippingAddress->full_name,
                'phone' => $order->shippingAddress->phone_number,
                'full_address' => $order->shippingAddress->full_address,
                'postal_code' => $order->shippingAddress->postal_code,
            ] : null,
            'allowedStatuses' => $this->allowedStatuses($order),
            'shipping' => $this->shipmentService->tracking($order),
            'providers' => collect($this->shipmentService->providers())
                ->map(fn (array $provider) => $provider['label'])
                ->all(),
            'canHandover' => $this->shipmentService->canHandover($order),
        ]);
    }

    /**
     * Only the seller's own actions are exposed. Shipping states are driven by
     * the shipment card, completion is driven by the customer and returns by
     * the returns flow.
     *
     * @return list<array{value: string, label: string}>
     */
    private function allowedStatuses(Order $order): array
    {
        $statuses = match ($order->status) {
            OrderStatus::PENDING_CONFIRMATION => [OrderStatus::PROCESSING, OrderStatus::CANCELLED],
            OrderStatus::PROCESSING, OrderStatus::PENDING_ASSIGNMENT => $order->shippingDetail ? [] : [OrderStatus::CANCELLED],
            default => [],
        };

        return array_map(
            fn (OrderStatus $status) => ['value' => $status->value, 'label' => $this->statusService->label($status)],
            $statuses,
        );
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeSellerAccess($order);

        $data = $request->validate([
            'status' => ['required', Rule::enum(OrderStatus::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $target = OrderStatus::from($data['status']);

        if (in_array($target, [OrderStatus::PENDING_ASSIGNMENT, OrderStatus::ASSIGNED_TO_SHIPPER], true)) {
            return back()->withErrors(['status' => 'Trạng thái này được cập nhật tự động khi bàn giao vận chuyển.']);
        }

        if (in_array($target, [OrderStatus::DELIVERING, OrderStatus::DELIVERED], true)) {
            if (! $order->shippingDetail()->exists()) {
                return back()->withErrors(['status' => 'Vui lòng bàn giao đơn cho đơn vị vận chuyển trước khi cập nhật trạng thái giao hàng.']);
            }

            return back()->withErrors(['status' => 'Trạng thái giao hàng được cập nhật trong mục Vận chuyển.']);
        }

        if ($target === OrderStatus::CANCELLED && $order->shippingDetail()->exists()) {
            return back()->withErrors(['status' => 'Đơn đã bàn giao vận chuyển, không thể huỷ. Vui lòng liên hệ quản trị viên.']);
        }

        if (in_array($target, [OrderStatus::COMPLETED, OrderStatus::RETURNED], true)) {
            return back()->withErrors(['status' => 'Trạng thái này không thể cập nhật từ trang người bán.']);
        }

        try {
            $this->statusService->transition($order, $target, $request->user(), $data['note'] ?? null);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['status' => $exception->getMessage()]);
        }

        return back()->with('success', 'Cập nhật trạng thái đơn hàng thành công.');
    }

    public function handover(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeSellerAccess($order);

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
        $this->authorizeSellerAccess($order);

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
        $this->authorizeSellerAccess($order);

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
}
