<?php

namespace App\Enums;

enum ShippingStatus: string
{
    case PENDING = 'pending';
    case IN_TRANSIT = 'in_transit';
    case OUT_FOR_DELIVERY = 'out_for_delivery';
    case DELIVERED = 'delivered';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Chờ lấy hàng',
            self::IN_TRANSIT => 'Đang vận chuyển',
            self::OUT_FOR_DELIVERY => 'Đang giao',
            self::DELIVERED => 'Đã giao',
            self::CANCELLED => 'Đã huỷ',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status) => $status->value, self::cases());
    }
}
