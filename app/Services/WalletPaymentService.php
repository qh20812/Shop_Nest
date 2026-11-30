<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WalletTransaction;
use Exception;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Charges an order against a customer's prepaid ShopNest wallet.
 *
 * The debit, the payment transaction, the paid status and the stock commit
 * all live in one database transaction, so a failure at any step leaves the
 * wallet and the inventory exactly as they were.
 */
class WalletPaymentService
{
    public function __construct(
        private WalletService $walletService,
        private InventoryService $inventoryService,
    ) {}

    public function pay(Order $order, User $user): void
    {
        DB::transaction(function () use ($order, $user) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->order_id);

            if ((int) $locked->customer_id !== (int) $user->id) {
                throw new InvalidArgumentException(__('You cannot pay for this order.'));
            }

            // Idempotent: a retried submit must not charge the wallet twice.
            if ($locked->payment_status === PaymentStatus::PAID) {
                return;
            }

            if (in_array($locked->status, [OrderStatus::CANCELLED, OrderStatus::RETURNED], true)) {
                throw new InvalidArgumentException(__('This order can no longer be paid.'));
            }

            $wallet = $this->walletService->forUser($user->id);

            if (! $wallet->isActive()) {
                throw new InvalidArgumentException(__('Your ShopNest wallet is locked. Please contact support.'));
            }

            $amount = round((float) $locked->total_amount, 2);
            $debit = null;

            if ($amount > 0) {
                try {
                    $debit = $this->walletService->debit(
                        $wallet->wallet_id,
                        $amount,
                        WalletTransaction::TYPE_PURCHASE,
                        __('Order payment :number', ['number' => $locked->order_number]),
                        'order',
                        $locked->order_id,
                        false,
                    );
                } catch (Exception $exception) {
                    if (str_contains($exception->getMessage(), 'Insufficient wallet balance')) {
                        throw new InvalidArgumentException(__('Your wallet balance is not enough for this order.'));
                    }

                    throw $exception;
                }
            }

            $transaction = Transaction::create([
                'order_id' => $locked->order_id,
                'type' => 'payment',
                'amount' => $amount,
                'currency' => $locked->currency ?? 'VND',
                'gateway' => 'wallet',
                'gateway_transaction_id' => $debit ? 'wallet-'.$debit->transaction_id : null,
                'status' => 'completed',
                'raw_payload' => [
                    'wallet_id' => $wallet->wallet_id,
                    'wallet_transaction_id' => $debit?->transaction_id,
                ],
            ]);

            $locked->forceFill([
                'payment_status' => PaymentStatus::PAID,
                'payment_transaction_id' => $transaction->gateway_transaction_id,
                'status' => $locked->status === OrderStatus::PENDING_CONFIRMATION
                    ? OrderStatus::PROCESSING
                    : $locked->status,
            ])->save();

            $this->inventoryService->commitReservedForOrder($locked);
        });
    }
}
