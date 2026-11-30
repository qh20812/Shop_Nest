<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\SellerEarning;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Notifications\SellerEarningNotification;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Moves a marketplace order's seller share into the seller wallet.
 *
 * Money lives in the platform Stripe account; this service only records what
 * the platform owes each seller. One row per (order, seller) is the idempotency
 * key, so duplicate webhooks, retried observers or a paid+delivered double
 * event cannot credit a seller twice.
 */
class SellerEarningService
{
    public function __construct(private WalletService $walletService) {}

    /**
     * Credit every seller of an order that is delivered and fully paid.
     *
     * COD orders only reach `paid` when an admin records the collection, so the
     * same call covers both Stripe (paid before delivery) and cash on delivery.
     */
    public function recordForOrder(Order $order): void
    {
        if ($order->payment_status !== PaymentStatus::PAID) {
            return;
        }

        if (! in_array($order->status, [OrderStatus::DELIVERED, OrderStatus::COMPLETED], true)) {
            return;
        }

        $order->loadMissing('items');

        $itemsBySeller = $order->items
            ->filter(fn ($item) => $item->seller_id !== null)
            ->groupBy(fn ($item) => (int) $item->seller_id);

        foreach ($itemsBySeller as $sellerId => $items) {
            try {
                $this->recordSellerEarning($order, (int) $sellerId, $items);
            } catch (Throwable $exception) {
                // Payment and fulfilment must not fail because a wallet write
                // failed; log loudly and let an admin reconcile.
                Log::error('seller_earning.record_failed', [
                    'order_id' => $order->order_id,
                    'seller_id' => $sellerId,
                    'message' => $exception->getMessage(),
                ]);
            }
        }
    }

    /**
     * Take money back when an order is returned or refunded.
     *
     * `$amount` null reverses everything still outstanding. A number is split
     * across sellers in proportion to their share of the order.
     */
    public function reverseForOrder(Order $order, ?float $amount = null, string $reason = 'order_reversed'): void
    {
        $earnings = SellerEarning::query()
            ->where('order_id', $order->order_id)
            ->where('status', SellerEarning::STATUS_AVAILABLE)
            ->get();

        if ($earnings->isEmpty()) {
            return;
        }

        $plan = $this->planReversals($earnings, $amount);

        foreach ($plan as [$earning, $reversalAmount]) {
            try {
                $this->reverseEarning($earning, $reversalAmount, $reason);
            } catch (Throwable $exception) {
                Log::error('seller_earning.reverse_failed', [
                    'earning_id' => $earning->earning_id,
                    'order_id' => $order->order_id,
                    'message' => $exception->getMessage(),
                ]);
            }
        }
    }

    /**
     * Take money back for a customer refund.
     *
     * The refunded amount is order money, but the seller only ever received
     * their net share, so the reversal is scaled by net/order total. Refunding
     * a customer 40% of the order therefore reverses 40% of the seller net,
     * not 40% of the customer's gross.
     */
    public function reverseForRefund(Order $order, float $customerRefundAmount): void
    {
        $orderTotal = (float) $order->total_amount;

        if ($orderTotal <= 0 || $customerRefundAmount <= 0) {
            return;
        }

        $ratio = min(1.0, $customerRefundAmount / $orderTotal);

        $earnings = SellerEarning::query()
            ->where('order_id', $order->order_id)
            ->where('status', SellerEarning::STATUS_AVAILABLE)
            ->get();

        foreach ($earnings as $earning) {
            $share = round($earning->outstandingAmount() * $ratio, 2);

            if ($share <= 0) {
                continue;
            }

            try {
                $this->reverseEarning($earning, $share, 'partial_refund');
            } catch (Throwable $exception) {
                Log::error('seller_earning.refund_reverse_failed', [
                    'earning_id' => $earning->earning_id,
                    'order_id' => $order->order_id,
                    'message' => $exception->getMessage(),
                ]);
            }
        }
    }

    /**
     * @param  EloquentCollection<int, SellerEarning>  $earnings
     * @return list<array{0: SellerEarning, 1: float}>
     */
    private function planReversals(EloquentCollection $earnings, ?float $amount): array
    {
        $outstanding = [];

        foreach ($earnings as $earning) {
            $remaining = $earning->outstandingAmount();

            if ($remaining > 0) {
                $outstanding[] = ['earning' => $earning, 'remaining' => $remaining];
            }
        }

        if ($outstanding === []) {
            return [];
        }

        if ($amount === null) {
            return array_map(fn (array $row) => [$row['earning'], $row['remaining']], $outstanding);
        }

        $totalOutstanding = array_sum(array_column($outstanding, 'remaining'));

        if ($totalOutstanding <= 0) {
            return [];
        }

        $toReverse = min(max(0, $amount), $totalOutstanding);
        $plan = [];
        $allocated = 0.0;
        $lastIndex = count($outstanding) - 1;

        foreach ($outstanding as $index => $row) {
            $share = $index === $lastIndex
                ? round($toReverse - $allocated, 2)
                : round($toReverse * ($row['remaining'] / $totalOutstanding), 2);

            $share = min($share, $row['remaining']);

            if ($share <= 0) {
                continue;
            }

            $allocated = round($allocated + $share, 2);
            $plan[] = [$row['earning'], $share];
        }

        return $plan;
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     */
    private function recordSellerEarning(Order $order, int $sellerId, Collection $items): void
    {
        try {
            DB::transaction(function () use ($order, $sellerId, $items) {
                $alreadyRecorded = SellerEarning::query()
                    ->where('order_id', $order->order_id)
                    ->where('seller_id', $sellerId)
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyRecorded) {
                    return;
                }

                $gross = round((float) $items->sum('total_price'), 2);
                $discount = round((float) $items->sum('discount_share'), 2);
                $taxable = max(0, round($gross - $discount, 2));

                $commission = 0.0;
                $fallbackRate = (float) config('marketplace.default_commission_rate', 10);

                foreach ($items as $item) {
                    $itemNet = max(0, (float) $item->total_price - (float) $item->discount_share);
                    $rate = $item->commission_rate !== null ? (float) $item->commission_rate : $fallbackRate;
                    $commission += round($itemNet * $rate / 100, 2);
                }

                $commission = round($commission, 2);
                $net = round($taxable - $commission, 2);

                // Keep one meaningful rate on the row even when a seller has
                // products in shops with different commission rates.
                $effectiveRate = $taxable > 0 ? round($commission / $taxable * 100, 2) : $fallbackRate;

                $wallet = $this->walletService->forUser($sellerId);

                if (! $wallet->isActive()) {
                    Log::warning('seller_earning.wallet_inactive', [
                        'order_id' => $order->order_id,
                        'seller_id' => $sellerId,
                        'wallet_id' => $wallet->wallet_id,
                    ]);

                    return;
                }

                $earning = SellerEarning::create([
                    'order_id' => $order->order_id,
                    'seller_id' => $sellerId,
                    'wallet_id' => $wallet->wallet_id,
                    'gross_amount' => $gross,
                    'discount_amount' => $discount,
                    'commission_rate' => $effectiveRate,
                    'commission_amount' => $commission,
                    'net_amount' => $net,
                    'reversed_amount' => 0,
                    'status' => SellerEarning::STATUS_AVAILABLE,
                    'metadata' => [
                        'order_number' => $order->order_number,
                        'payment_method' => $order->payment_method,
                    ],
                ]);

                if ($net <= 0) {
                    return;
                }

                $transaction = $this->walletService->credit(
                    $wallet->wallet_id,
                    $net,
                    WalletTransaction::TYPE_EARNING,
                    'Earning for order '.$order->order_number,
                    'seller_earning',
                    $earning->earning_id,
                    false,
                    true,
                    false,
                    [
                        'order_id' => $order->order_id,
                        'gross_amount' => $gross,
                        'discount_amount' => $discount,
                        'commission_amount' => $commission,
                    ],
                );

                $earning->update(['wallet_transaction_id' => $transaction->transaction_id]);

                $this->notifySeller($sellerId, $earning, $net);
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                Log::info('seller_earning.duplicate_ignored', [
                    'order_id' => $order->order_id,
                    'seller_id' => $sellerId,
                ]);

                return;
            }

            throw $exception;
        }
    }

    /**
     * In-app row always lands; the queued mail is best effort so a mail
     * transport failure can never roll back a wallet credit.
     */
    private function notifySeller(int $sellerId, SellerEarning $earning, float $net): void
    {
        try {
            $seller = User::find($sellerId);

            if (! $seller) {
                return;
            }

            NotificationService::sendToUser(
                $seller,
                'Earnings credited',
                'Order '.($earning->metadata['order_number'] ?? '#'.$earning->order_id)
                    .' added '.number_format($net, 0, ',', '.').' VND to your wallet.',
                NotificationType::SELLER_PAYMENT_RECEIVED,
                $earning->order,
            );

            if ($seller->email) {
                $seller->notify(new SellerEarningNotification($earning));
            }
        } catch (Throwable $exception) {
            Log::warning('seller_earning.notify_failed', [
                'earning_id' => $earning->earning_id,
                'seller_id' => $sellerId,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    private function reverseEarning(SellerEarning $earning, float $amount, string $reason): void
    {
        DB::transaction(function () use ($earning, $amount, $reason) {
            $locked = SellerEarning::query()->lockForUpdate()->findOrFail($earning->earning_id);
            $remaining = $locked->outstandingAmount();
            $toReverse = round(min($remaining, $amount), 2);

            if ($toReverse <= 0) {
                return;
            }

            $this->walletService->debit(
                $locked->wallet_id,
                $toReverse,
                WalletTransaction::TYPE_EARNING_REVERSAL,
                'Earning reversal for order '.($locked->metadata['order_number'] ?? $locked->order_id),
                'seller_earning',
                $locked->earning_id,
                false,
                false,
                true,
                ['reason' => $reason, 'order_id' => $locked->order_id],
            );

            $reversed = round((float) $locked->reversed_amount + $toReverse, 2);

            $locked->update([
                'reversed_amount' => $reversed,
                'status' => $reversed >= (float) $locked->net_amount - 0.001
                    ? SellerEarning::STATUS_REVERSED
                    : SellerEarning::STATUS_AVAILABLE,
            ]);

            Log::info('seller_earning.reversed', [
                'earning_id' => $locked->earning_id,
                'order_id' => $locked->order_id,
                'seller_id' => $locked->seller_id,
                'amount' => $toReverse,
                'reason' => $reason,
            ]);
        });
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $code = $exception->errorInfo[1] ?? null;

        return $code === 1062
            || str_contains($exception->getMessage(), 'UNIQUE constraint failed');
    }
}
