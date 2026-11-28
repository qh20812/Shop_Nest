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

        $order->load(['customer', 'shippingAddress', 'items.variant.product', 'shippingDetail', 'statusEvents']);

        return Inertia::render('Seller/Orders/Show', [
            'order' => $order,
            'allowedStatuses' => array_map(
                fn (OrderStatus $status) => ['value' => $status->value, 'label' => $this->statusService->label($status)],
                $this->statusService->allowedTransitions($order->status),
            ),
            'shipping' => $this->shipmentService->tracking($order),
            'providers' => collect($this->shipmentService->providers())
                ->map(fn (array $provider) => $provider['label'])
                ->all(),
            'canHandover' => $this->shipmentService->canHandover($order),
        ]);
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeSellerAccess($order);

        $data = $request->validate([
            'status' => ['required', Rule::enum(OrderStatus::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->statusService->transition($order, OrderStatus::from($data['status']), $request->user(), $data['note'] ?? null);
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
            'provider_name' => ['nullable', 'string', 'max:100'],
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
            return back()->withErrors(['tracking_number' => $exception->getMessage()]);
        }

        return back()->with('success', 'Đã bàn giao đơn hàng cho đơn vị vận chuyển.');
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
