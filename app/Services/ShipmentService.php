<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShippingStatus;
use App\Models\Order;
use App\Models\ShippingDetail;
use App\Models\Transaction;
use App\Models\User;
use InvalidArgumentException;

class ShipmentService
{
    /**
     * @var array<string, list<string>>
     */
    private const SHIPPING_TRANSITIONS = [
        'pending' => ['in_transit', 'cancelled'],
        'in_transit' => ['out_for_delivery', 'delivered', 'cancelled'],
        'out_for_delivery' => ['delivered', 'cancelled'],
        'delivered' => [],
        'cancelled' => [],
    ];

    public function __construct(private OrderStatusService $statusService) {}

    /**
     * @return array<string, array{label: string, tracking_url: string|null, requires_name?: bool, enabled?: bool}>
     */
    public function providers(): array
    {
        return array_filter(
            config('shipping.providers', []),
            fn (array $provider) => (bool) ($provider['enabled'] ?? true),
        );
    }

    /**
     * Providers that already have shipments must keep their label even after
     * an admin turns them off for new handovers.
     *
     * @return array{label: string, tracking_url: string|null, requires_name?: bool, enabled?: bool}|null
     */
    private function providerConfig(string $key): ?array
    {
        return config("shipping.providers.{$key}");
    }

    public function canHandover(Order $order): bool
    {
        return in_array($order->status, [OrderStatus::PROCESSING, OrderStatus::PENDING_ASSIGNMENT], true)
            && ! $order->shippingDetail()->exists();
    }

    public function handover(Order $order, string $provider, ?string $providerName, string $trackingNumber, ?User $actor = null): ShippingDetail
    {
        $providers = $this->providers();

        if (! array_key_exists($provider, $providers)) {
            throw new InvalidArgumentException('Đơn vị vận chuyển không hợp lệ.');
        }

        if (($providers[$provider]['requires_name'] ?? false) && trim((string) $providerName) === '') {
            throw new InvalidArgumentException('Vui lòng nhập tên đơn vị vận chuyển.');
        }

        $trackingNumber = trim($trackingNumber);

        if ($trackingNumber === '') {
            throw new InvalidArgumentException('Vui lòng nhập mã vận đơn.');
        }

        if ($order->shippingDetail()->exists()) {
            throw new InvalidArgumentException('Đơn hàng đã có thông tin vận chuyển.');
        }

        if (! in_array($order->status, [OrderStatus::PROCESSING, OrderStatus::PENDING_ASSIGNMENT], true)) {
            throw new InvalidArgumentException('Chỉ có thể bàn giao đơn đang chuẩn bị hoặc chờ bàn giao.');
        }

        $detail = ShippingDetail::create([
            'order_id' => $order->order_id,
            'shipping_provider' => $provider,
            'provider_name' => $provider === 'other' ? trim((string) $providerName) : null,
            'tracking_number' => $trackingNumber,
            'status' => ShippingStatus::IN_TRANSIT,
            'shipping_fee' => $order->shipping_fee,
            'status_history' => [$this->historyEntry(ShippingStatus::IN_TRANSIT, $actor, 'Đã bàn giao cho đơn vị vận chuyển.')],
        ]);

        if ($order->status === OrderStatus::PROCESSING) {
            $this->statusService->transition($order, OrderStatus::PENDING_ASSIGNMENT, $actor, 'Chuẩn bị bàn giao vận chuyển.');
        }

        $this->statusService->transition($order, OrderStatus::ASSIGNED_TO_SHIPPER, $actor, 'Đã bàn giao cho '.$this->providerLabel($detail).'.');

        $this->notify($order, 'Đơn hàng đã được bàn giao vận chuyển', 'Đơn '.$order->order_number.' đang được '.$this->providerLabel($detail).' vận chuyển.');

        return $detail->fresh();
    }

    public function updateTracking(Order $order, string $provider, ?string $providerName, string $trackingNumber, ?User $actor = null): ShippingDetail
    {
        $providers = $this->providers();

        if (! array_key_exists($provider, $providers)) {
            throw new InvalidArgumentException('Đơn vị vận chuyển không hợp lệ.');
        }

        if (($providers[$provider]['requires_name'] ?? false) && trim((string) $providerName) === '') {
            throw new InvalidArgumentException('Vui lòng nhập tên đơn vị vận chuyển.');
        }

        $trackingNumber = trim($trackingNumber);

        if ($trackingNumber === '') {
            throw new InvalidArgumentException('Vui lòng nhập mã vận đơn.');
        }

        $detail = $order->shippingDetail;

        if (! $detail) {
            throw new InvalidArgumentException('Đơn hàng chưa có thông tin vận chuyển.');
        }

        if (! in_array($detail->status, [ShippingStatus::IN_TRANSIT, ShippingStatus::OUT_FOR_DELIVERY], true)) {
            throw new InvalidArgumentException('Không thể sửa mã vận đơn ở trạng thái hiện tại.');
        }

        $history = $detail->status_history ?? [];
        $history[] = $this->historyEntry($detail->status, $actor, 'Cập nhật mã vận đơn: '.$trackingNumber);

        $detail->update([
            'shipping_provider' => $provider,
            'provider_name' => $provider === 'other' ? trim((string) $providerName) : null,
            'tracking_number' => $trackingNumber,
            'status_history' => $history,
        ]);

        return $detail->fresh();
    }

    /**
     * Keep the shipment record in sync when the order is cancelled.
     * This intentionally does not touch the order status to avoid observer recursion.
     */
    public function markCancelledForOrder(Order $order, ?string $note = null): void
    {
        $detail = $order->shippingDetail()->first();

        if (! $detail || $detail->status === ShippingStatus::CANCELLED) {
            return;
        }

        $history = $detail->status_history ?? [];
        $history[] = $this->historyEntry(ShippingStatus::CANCELLED, null, $note ?? 'Đơn hàng đã huỷ.');

        $detail->update([
            'status' => ShippingStatus::CANCELLED,
            'status_history' => $history,
        ]);
    }

    public function updateStatus(Order $order, ShippingStatus $status, ?User $actor = null, ?string $note = null): ShippingDetail
    {
        $detail = $order->shippingDetail;

        if (! $detail) {
            throw new InvalidArgumentException('Đơn hàng chưa có thông tin vận chuyển.');
        }

        $current = $detail->status;

        if ($current === $status) {
            return $detail;
        }

        if (! in_array($status->value, self::SHIPPING_TRANSITIONS[$current->value] ?? [], true)) {
            throw new InvalidArgumentException("Không thể chuyển vận chuyển từ {$current->label()} sang {$status->label()}.");
        }

        $history = $detail->status_history ?? [];
        $history[] = $this->historyEntry($status, $actor, $note);

        $detail->update([
            'status' => $status,
            'status_history' => $history,
        ]);

        $mapped = match ($status) {
            ShippingStatus::IN_TRANSIT => OrderStatus::ASSIGNED_TO_SHIPPER,
            ShippingStatus::OUT_FOR_DELIVERY => OrderStatus::DELIVERING,
            ShippingStatus::DELIVERED => OrderStatus::DELIVERED,
            ShippingStatus::CANCELLED => OrderStatus::CANCELLED,
            default => null,
        };

        if ($mapped && $this->statusService->canTransition($order->status, $mapped)) {
            $this->statusService->transition($order, $mapped, $actor, $note ?? $status->label());
        }

        if ($status === ShippingStatus::OUT_FOR_DELIVERY) {
            $this->notify($order, 'Đơn hàng đang giao', 'Đơn '.$order->order_number.' đang trên đường giao đến bạn.');
        }

        if ($status === ShippingStatus::DELIVERED) {
            $this->notify($order, 'Đơn hàng đã giao', 'Đơn '.$order->order_number.' đã giao. Hãy xác nhận khi bạn nhận được hàng.');
        }

        return $detail->fresh();
    }

    public function confirmCodCollected(Order $order, User $admin): Transaction
    {
        if (! in_array((string) $order->payment_method, ['1', 'cod'], true)) {
            throw new InvalidArgumentException('Đơn hàng không phải COD.');
        }

        if ($order->payment_status === PaymentStatus::PAID) {
            throw new InvalidArgumentException('Đơn hàng đã được ghi nhận thanh toán.');
        }

        $transaction = Transaction::create([
            'order_id' => $order->order_id,
            'type' => 'payment',
            'amount' => $order->total_amount,
            'currency' => $order->currency ?? 'VND',
            'gateway' => 'cod',
            'gateway_transaction_id' => 'COD-'.$order->order_id,
            'status' => 'completed',
            'raw_payload' => [
                'collected_by' => $admin->id,
                'collected_at' => now()->toIso8601String(),
            ],
        ]);

        $order->update(['payment_status' => PaymentStatus::PAID]);

        $this->notify($order, 'Đã thu tiền COD', 'ShopNest đã ghi nhận thanh toán cho đơn '.$order->order_number.'.');

        return $transaction;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function tracking(Order $order): ?array
    {
        $detail = $order->shippingDetail;

        if (! $detail) {
            return null;
        }

        $provider = $this->providerConfig($detail->shipping_provider);
        $url = $provider['tracking_url'] ?? null;
        $trackingNumber = (string) $detail->tracking_number;
        $isDemoCode = str_starts_with(strtoupper($trackingNumber), 'DEMO-');

        return [
            'provider' => $detail->shipping_provider,
            'provider_name' => $detail->shipping_provider === 'other' ? $detail->provider_name : null,
            'provider_label' => $this->providerLabel($detail),
            'tracking_number' => $trackingNumber,
            'tracking_url' => $url && ! $isDemoCode ? str_replace('{tracking}', $trackingNumber, $url) : null,
            'status' => $detail->status->value,
            'status_label' => $detail->status->label(),
            'history' => array_values($detail->status_history ?? []),
        ];
    }

    public function providerLabel(ShippingDetail $detail): string
    {
        if ($detail->shipping_provider === 'other') {
            return $detail->provider_name ?: 'Đơn vị vận chuyển';
        }

        return $this->providerConfig($detail->shipping_provider)['label'] ?? $detail->shipping_provider;
    }

    /**
     * @return array{status: string, label: string, note: string|null, at: string, actor_id: int|null}
     */
    private function historyEntry(ShippingStatus $status, ?User $actor, ?string $note): array
    {
        return [
            'status' => $status->value,
            'label' => $status->label(),
            'note' => $note,
            'at' => now()->toIso8601String(),
            'actor_id' => $actor?->id,
        ];
    }

    private function notify(Order $order, string $title, string $content): void
    {
        if (! $order->customer) {
            return;
        }

        NotificationService::sendToUser(
            $order->customer,
            $title,
            $content,
            NotificationType::CUSTOMER_DELIVERY_UPDATE,
            $order,
            route('user.orders.show', $order->order_id),
        );
    }
}
