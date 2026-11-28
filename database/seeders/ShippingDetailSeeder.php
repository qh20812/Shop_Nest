<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\ShippingDetail;
use Illuminate\Database\Seeder;

class ShippingDetailSeeder extends Seeder
{
    public function run(): void
    {
        $orders = Order::all();
        $providers = ['Giao Hàng Nhanh', 'Giao Hàng Tiết Kiệm', 'Viettel Post', 'VNPost'];

        if (ShippingDetail::query()->exists()) {
            $this->command?->info('Shipping details already seeded, skipping.');

            return;
        }

        foreach ($orders as $order) {
            // Map order status to shipping status (named states).
            $shippingStatus = match ($order->status->value) {
                'pending_confirmation', 'processing' => 'pending',
                'pending_assignment' => 'pending',
                'assigned_to_shipper' => 'in_transit',
                'delivering' => 'out_for_delivery',
                'delivered', 'completed' => 'delivered',
                'cancelled', 'returned' => 'cancelled',
                default => 'pending'
            };

            ShippingDetail::create([
                'order_id' => $order->order_id,
                'shipping_provider' => $providers[array_rand($providers)],
                'tracking_number' => 'TRACK'.strtoupper(fake()->bothify('??######')),
                'status' => $shippingStatus,
                'shipping_fee' => $order->shipping_fee,
            ]);
        }
    }
}
