<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Completes orders whose total is zero (for example a 100% discount) without
 * sending the customer through a payment gateway.
 */
class FreeOrderPaymentService
{
    public function __construct(private InventoryService $inventoryService) {}

    public function pay(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->order_id);

            if ($locked->payment_status === PaymentStatus::PAID) {
                return;
            }

            Transaction::create([
                'order_id' => $locked->order_id,
                'type' => 'payment',
                'amount' => 0,
                'currency' => $locked->currency ?? 'VND',
                'gateway' => 'free',
                'status' => 'completed',
                'raw_payload' => ['reason' => 'order_total_zero'],
            ]);

            $locked->forceFill([
                'payment_status' => PaymentStatus::PAID,
                'status' => $locked->status === OrderStatus::PENDING_CONFIRMATION
                    ? OrderStatus::PROCESSING
                    : $locked->status,
            ])->save();

            $this->inventoryService->commitReservedForOrder($locked);
        });
    }
}
