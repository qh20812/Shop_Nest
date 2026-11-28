<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OrderStatusService
{
    /**
     * Only forward moves are allowed; terminal states stay terminal.
     *
     * @var array<string, list<string>>
     */
    private const TRANSITIONS = [
        'pending_confirmation' => ['processing', 'cancelled'],
        'processing' => ['pending_assignment', 'cancelled'],
        'pending_assignment' => ['assigned_to_shipper', 'cancelled'],
        'assigned_to_shipper' => ['delivering', 'cancelled'],
        'delivering' => ['delivered', 'cancelled'],
        'delivered' => ['completed', 'returned'],
        'completed' => ['returned'],
        'cancelled' => [],
        'returned' => [],
    ];

    /**
     * @return list<OrderStatus>
     */
    public function allowedTransitions(OrderStatus $status): array
    {
        return array_map(
            static fn (string $value) => OrderStatus::from($value),
            self::TRANSITIONS[$status->value] ?? [],
        );
    }

    public function canTransition(OrderStatus $from, OrderStatus $to): bool
    {
        return in_array($to->value, self::TRANSITIONS[$from->value] ?? [], true);
    }

    public function label(OrderStatus $status): string
    {
        return match ($status) {
            OrderStatus::PENDING_CONFIRMATION => 'Chờ người bán xác nhận',
            OrderStatus::PROCESSING => 'Đang chuẩn bị hàng',
            OrderStatus::PENDING_ASSIGNMENT => 'Chờ bàn giao vận chuyển',
            OrderStatus::ASSIGNED_TO_SHIPPER => 'Đã giao vận chuyển',
            OrderStatus::DELIVERING => 'Đang giao',
            OrderStatus::DELIVERED => 'Đã giao, chờ xác nhận',
            OrderStatus::COMPLETED => 'Hoàn tất',
            OrderStatus::CANCELLED => 'Đã huỷ',
            OrderStatus::RETURNED => 'Đã trả hàng',
        };
    }

    public function transition(Order $order, OrderStatus $to, ?User $actor = null, ?string $note = null): void
    {
        $from = $order->status;

        if (! $from instanceof OrderStatus || $from === $to) {
            return;
        }

        if (! $this->canTransition($from, $to)) {
            throw new InvalidArgumentException("Cannot move order from {$from->value} to {$to->value}.");
        }

        DB::transaction(function () use ($order, $from, $to, $actor, $note) {
            $attributes = ['status' => $to];

            if ($to === OrderStatus::ASSIGNED_TO_SHIPPER && ! $order->shipped_at) {
                $attributes['shipped_at'] = now();
            }

            if ($to === OrderStatus::DELIVERED && ! $order->delivered_at) {
                $attributes['delivered_at'] = now();
            }

            $order->update($attributes);

            OrderStatusEvent::create([
                'order_id' => $order->order_id,
                'from_status' => $from->value,
                'to_status' => $to->value,
                'actor_id' => $actor?->id,
                'note' => $note,
            ]);
        });
    }
}
