<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RefundService
{
    public function __construct(private SellerEarningService $sellerEarningService) {}

    public function paidAmount(Order $order): float
    {
        return (float) $order->transactions()
            ->where('type', 'payment')
            ->where('status', 'completed')
            ->sum('amount');
    }

    public function refundedAmount(Order $order): float
    {
        return (float) $order->transactions()
            ->where('type', 'refund')
            ->where('status', 'completed')
            ->sum('amount');
    }

    public function available(Order $order): float
    {
        return max(0, $this->paidAmount($order) - $this->refundedAmount($order));
    }

    /**
     * @return array{status: string, amount: float, refunded_total: float, message: string}
     */
    public function refund(Order $order, float $amount, string $reason, User $admin, bool $manual = false): array
    {
        $available = $this->available($order);

        if ($amount <= 0 || $amount > $available + 0.001) {
            return [
                'status' => 'failed',
                'amount' => 0,
                'refunded_total' => $this->refundedAmount($order),
                'message' => 'Số tiền hoàn không hợp lệ.',
            ];
        }

        $payment = $order->transactions()
            ->where('type', 'payment')
            ->where('status', 'completed')
            ->latest('id')
            ->first();

        $gateway = $payment?->gateway === 'stripe' ? 'stripe' : 'cod';

        if ($gateway === 'stripe') {
            $result = PaymentService::make('stripe')->refund($order, $amount, $reason);

            if ($result['status'] === 'refunded') {
                if ($result['refund_id'] && Transaction::where('type', 'refund')->where('gateway_transaction_id', $result['refund_id'])->exists()) {
                    return [
                        'status' => 'refunded',
                        'amount' => $amount,
                        'refunded_total' => $this->refundedAmount($order),
                        'message' => 'Khoản hoàn tiền này đã được ghi nhận trước đó.',
                    ];
                }

                $this->record($order, $amount, $reason, $admin, 'stripe', $result['refund_id']);

                return [
                    'status' => 'refunded',
                    'amount' => $amount,
                    'refunded_total' => $this->refundedAmount($order),
                    'message' => 'Đã hoàn tiền qua Stripe.',
                ];
            }

            if ($result['status'] === 'failed') {
                return [
                    'status' => 'failed',
                    'amount' => 0,
                    'refunded_total' => $this->refundedAmount($order),
                    'message' => 'Stripe không xử lý được hoàn tiền: '.$result['message'],
                ];
            }

            if (! $manual) {
                return [
                    'status' => 'manual_required',
                    'amount' => $amount,
                    'refunded_total' => $this->refundedAmount($order),
                    'message' => 'Không tìm thấy giao dịch Stripe. Có thể ghi nhận hoàn tiền thủ công.',
                ];
            }
        } elseif (! $manual) {
            return [
                'status' => 'manual_required',
                'amount' => $amount,
                'refunded_total' => $this->refundedAmount($order),
                'message' => 'Đơn COD cần ghi nhận hoàn tiền thủ công.',
            ];
        }

        $this->record($order, $amount, $reason, $admin, 'manual', null);

        return [
            'status' => 'manual',
            'amount' => $amount,
            'refunded_total' => $this->refundedAmount($order),
            'message' => 'Đã ghi nhận hoàn tiền thủ công.',
        ];
    }

    private function record(Order $order, float $amount, string $reason, User $admin, string $gateway, ?string $refundId): void
    {
        DB::transaction(function () use ($order, $amount, $reason, $admin, $gateway, $refundId) {
            Transaction::create([
                'order_id' => $order->order_id,
                'type' => 'refund',
                'amount' => $amount,
                'currency' => $order->currency ?? 'VND',
                'gateway' => $gateway,
                'gateway_transaction_id' => $refundId,
                'status' => 'completed',
                'raw_payload' => [
                    'reason' => $reason,
                    'processed_by' => $admin->id,
                    'mode' => $gateway === 'stripe' ? 'stripe' : 'manual',
                ],
            ]);

            $paid = $this->paidAmount($order);
            $refunded = $this->refundedAmount($order);

            if ($refunded + 0.001 >= $paid) {
                // The observer reverses the full seller earning when the order
                // flips to refunded.
                $order->update(['payment_status' => PaymentStatus::REFUNDED]);
            } else {
                // Partial refund: sellers keep the rest of their share, scaled
                // by how much of the order the customer got back.
                $this->sellerEarningService->reverseForRefund($order, $amount);
            }
        });
    }
}
