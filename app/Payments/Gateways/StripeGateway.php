<?php

namespace App\Payments\Gateways;

use App\Models\Order;
use App\Models\Transaction;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\PaymentConstants;
use App\Services\ExchangeRateService;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Stripe\StripeClient;
use Throwable;

class StripeGateway implements PaymentGateway
{
    /**
     * Stripe treats these currencies as zero-decimal (the amount is already the smallest unit).
     */
    private const ZERO_DECIMAL_CURRENCIES = [
        'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga',
        'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf',
    ];

    public function __construct(private StripeClient $stripe) {}

    public function createPayment(Order $order): string
    {
        $payload = $this->buildSessionPayload($order);

        $session = $this->stripe->checkout->sessions->create($payload, [
            'idempotency_key' => 'checkout-'.$order->order_id.'-'.substr(sha1(json_encode($payload)), 0, 12),
        ]);

        return $session->url;
    }

    /**
     * Build a Checkout Session whose total matches orders.total_amount exactly:
     * items + shipping, minus an order-level coupon for the promotion discount,
     * with a rounding adjustment as a last resort.
     *
     * @return array<string, mixed>
     */
    public function buildSessionPayload(Order $order): array
    {
        $order->loadMissing('items.variant.product');

        $currency = strtolower((string) config('services.stripe.currency', 'USD'));
        $orderCurrency = strtoupper((string) ($order->currency ?? 'VND'));
        $multiplier = $this->multiplierFor($currency);

        $expected = $this->toMinorUnits((float) $order->total_amount, $orderCurrency, $currency, $multiplier);

        if ($expected <= 0) {
            throw new InvalidArgumentException('Free orders do not need a Stripe checkout session.');
        }

        $lineItems = $this->buildLineItems($order);
        $lineTotal = $this->lineItemsTotal($lineItems);

        $discount = min(
            $this->toMinorUnits((float) $order->discount_amount, $orderCurrency, $currency, $multiplier),
            $lineTotal,
        );

        $discounts = [];

        if ($discount > 0) {
            $discounts[] = ['coupon' => $this->createDiscountCoupon($order, $discount, $currency, 'discount')];
        }

        $shortfall = $expected - ($lineTotal - $discount);

        if ($shortfall > 0) {
            $lineItems[] = $this->lineItem('Rounding adjustment', $shortfall, $currency);

            Log::warning('stripe.total_adjusted_up', [
                'order_id' => $order->order_id,
                'adjustment' => $shortfall,
            ]);
        } elseif ($shortfall < 0) {
            // Never charge more than the checkout page showed.
            $discounts[] = ['coupon' => $this->createDiscountCoupon($order, -$shortfall, $currency, 'adjustment')];

            Log::warning('stripe.total_adjusted_down', [
                'order_id' => $order->order_id,
                'adjustment' => -$shortfall,
            ]);
        }

        $payload = [
            'mode' => 'payment',
            'success_url' => url('/payments/stripe/return?status=success&order_id='.$order->order_id.'&session_id={CHECKOUT_SESSION_ID}'),
            'cancel_url' => url('/payments/stripe/return?status=cancel&order_id='.$order->order_id.'&session_id={CHECKOUT_SESSION_ID}'),
            'line_items' => $lineItems,
            'metadata' => ['order_id' => (string) $order->order_id],
        ];

        if ($discounts !== []) {
            $payload['discounts'] = $discounts;
        }

        return $payload;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function buildLineItems(Order $order): array
    {
        $order->loadMissing('items.variant.product');

        $currency = strtolower((string) config('services.stripe.currency', 'USD'));
        $orderCurrency = strtoupper((string) ($order->currency ?? 'VND'));
        $multiplier = $this->multiplierFor($currency);

        $lineItems = $order->items->map(function ($item) use ($orderCurrency, $currency, $multiplier) {
            $unitAmount = $this->toMinorUnits((float) $item->unit_price, $orderCurrency, $currency, $multiplier);

            return [
                'price_data' => [
                    'currency' => $currency,
                    'product_data' => ['name' => $item->variant?->product?->name ?? 'Order Item'],
                    'unit_amount' => $unitAmount,
                ],
                'quantity' => (int) $item->quantity,
            ];
        })->values()->all();

        $shipping = $this->toMinorUnits((float) $order->shipping_fee, $orderCurrency, $currency, $multiplier);

        if ($shipping > 0) {
            $lineItems[] = $this->lineItem('Shipping fee', $shipping, $currency);
        }

        return $lineItems;
    }

    /**
     * @param  list<array<string, mixed>>  $lineItems
     */
    public function lineItemsTotal(array $lineItems): int
    {
        return array_sum(array_map(
            fn (array $line): int => (int) ($line['price_data']['unit_amount'] ?? 0) * (int) ($line['quantity'] ?? 0),
            $lineItems,
        ));
    }

    /**
     * Convert a Stripe minor-unit amount back into the order currency.
     */
    public static function fromMinorUnits(int $amount, string $stripeCurrency, string $orderCurrency): float
    {
        $stripeCurrency = strtolower($stripeCurrency);
        $major = in_array($stripeCurrency, self::ZERO_DECIMAL_CURRENCIES, true)
            ? $amount
            : $amount / PaymentConstants::CENTS_MULTIPLIER;

        return round(ExchangeRateService::convert($major, strtoupper($stripeCurrency), strtoupper($orderCurrency)), 2);
    }

    /**
     * Verify the checkout session with Stripe before trusting the redirect. A success
     * redirect alone must never mark an order as paid.
     */
    public function handleReturn(array $payload): array
    {
        $status = strtolower((string) ($payload['status'] ?? 'cancel'));
        $sessionId = $payload['session_id'] ?? null;
        $orderId = $payload['order_id'] ?? null;

        if (in_array($status, ['cancel', 'canceled'], true)) {
            if (! $sessionId) {
                return [
                    'status' => 'canceled',
                    'transaction_id' => null,
                    'order_id' => null,
                    'message' => 'User canceled',
                ];
            }

            try {
                $session = $this->retrieveSession($sessionId);
            } catch (Throwable $exception) {
                return [
                    'status' => 'canceled',
                    'transaction_id' => null,
                    'order_id' => null,
                    'message' => 'User canceled',
                ];
            }

            $sessionOrderId = $session->metadata->order_id ?? null;

            if ($orderId !== null && $sessionOrderId !== null && (string) $orderId !== (string) $sessionOrderId) {
                return [
                    'status' => 'canceled',
                    'transaction_id' => null,
                    'order_id' => null,
                    'message' => 'Order mismatch',
                ];
            }

            return [
                'status' => 'canceled',
                'transaction_id' => null,
                'order_id' => $sessionOrderId,
                'message' => 'User canceled',
            ];
        }

        if (! in_array($status, ['success', 'succeeded'], true)) {
            return [
                'status' => 'failed',
                'transaction_id' => null,
                'order_id' => null,
                'message' => 'Unknown status',
            ];
        }

        if (! $sessionId) {
            return [
                'status' => 'pending',
                'transaction_id' => null,
                'order_id' => null,
                'message' => 'Missing checkout session; awaiting webhook confirmation',
            ];
        }

        try {
            $session = $this->retrieveSession($sessionId);
        } catch (Throwable $exception) {
            return [
                'status' => 'failed',
                'transaction_id' => null,
                'order_id' => null,
                'message' => 'Unable to verify checkout session',
            ];
        }

        $sessionOrderId = $session->metadata->order_id ?? null;

        if ($orderId !== null && $sessionOrderId !== null && (string) $orderId !== (string) $sessionOrderId) {
            return [
                'status' => 'failed',
                'transaction_id' => null,
                'order_id' => null,
                'message' => 'Order mismatch',
            ];
        }

        $paymentIntentId = $session->payment_intent ?? null;
        $resolvedOrderId = $sessionOrderId;
        $amount = $this->amountFromSession($session);

        if (($session->payment_status ?? null) !== 'paid') {
            return [
                'status' => 'pending',
                'transaction_id' => $paymentIntentId,
                'order_id' => $resolvedOrderId,
                'amount' => $amount,
                'currency' => $amount !== null ? strtoupper((string) ($session->currency ?? '')) : null,
                'message' => 'Payment has not been completed',
            ];
        }

        return [
            'status' => 'succeeded',
            'transaction_id' => $paymentIntentId,
            'order_id' => $resolvedOrderId,
            'amount' => $amount,
            'currency' => $amount !== null ? strtoupper((string) ($session->currency ?? '')) : null,
            'message' => 'Checkout completed',
        ];
    }

    /**
     * Retrieve a Checkout Session from Stripe. Extracted so tests can stub the API call.
     */
    protected function retrieveSession(string $sessionId): object
    {
        return $this->stripe->checkout->sessions->retrieve($sessionId, []);
    }

    public function handleWebhook(array $payload, ?string $signature = null): array
    {
        $type = $payload['type'] ?? '';
        if ($type !== 'checkout.session.completed') {
            return ['status' => 'ignored', 'transaction_id' => null, 'message' => 'Unhandled'];
        }

        $session = $payload['data']['object'] ?? [];
        $amountTotal = $session['amount_total'] ?? null;

        return [
            'status' => 'succeeded',
            'transaction_id' => $session['payment_intent'] ?? null,
            'order_id' => $session['metadata']['order_id'] ?? null,
            'amount_minor' => $amountTotal !== null ? (int) $amountTotal : null,
            'currency' => isset($session['currency']) ? strtoupper((string) $session['currency']) : null,
            'event_id' => $payload['id'] ?? null,
            'message' => 'Stripe checkout session completed',
        ];
    }

    public function refund(Order $order, float $amount, string $reason): array
    {
        $payment = Transaction::query()
            ->where('order_id', $order->order_id)
            ->where('type', 'payment')
            ->where('status', 'completed')
            ->latest('id')
            ->first();

        $paymentIntent = $payment?->gateway_transaction_id;

        if (! $paymentIntent) {
            return [
                'status' => 'manual_required',
                'refund_id' => null,
                'message' => 'No Stripe payment intent is stored for this order.',
            ];
        }

        try {
            $targetCurrency = strtolower((string) config('services.stripe.currency', 'USD'));
            $sourceCurrency = strtoupper((string) ($order->currency ?? 'VND'));

            $converted = ExchangeRateService::convert($amount, $sourceCurrency, strtoupper($targetCurrency));
            $multiplier = $this->multiplierFor($targetCurrency);

            $stripeAmount = max(1, (int) round($converted * $multiplier));

            $refund = $this->stripe->refunds->create([
                'payment_intent' => $paymentIntent,
                'amount' => $stripeAmount,
                'metadata' => [
                    'order_id' => (string) $order->order_id,
                    'reason' => mb_substr($reason, 0, 450),
                ],
            ], [
                'idempotency_key' => 'refund-'.$order->order_id.'-'.sha1($amount.'|'.$reason),
            ]);

            return [
                'status' => 'refunded',
                'refund_id' => $refund->id ?? null,
                'message' => 'Stripe refund created.',
            ];
        } catch (Throwable $exception) {
            return [
                'status' => 'failed',
                'refund_id' => null,
                'message' => $exception->getMessage(),
            ];
        }
    }

    private function multiplierFor(string $currency): int
    {
        return in_array(strtolower($currency), self::ZERO_DECIMAL_CURRENCIES, true)
            ? 1
            : PaymentConstants::CENTS_MULTIPLIER;
    }

    private function toMinorUnits(float $amount, string $sourceCurrency, string $targetCurrency, int $multiplier): int
    {
        $converted = ExchangeRateService::convert($amount, strtoupper($sourceCurrency), strtoupper($targetCurrency));

        return (int) round($converted * $multiplier);
    }

    /**
     * @return array<string, mixed>
     */
    private function lineItem(string $name, int $amount, string $currency): array
    {
        return [
            'price_data' => [
                'currency' => $currency,
                'product_data' => ['name' => $name],
                'unit_amount' => $amount,
            ],
            'quantity' => 1,
        ];
    }

    protected function createDiscountCoupon(Order $order, int $amountOff, string $currency, string $suffix): string
    {
        $coupon = $this->stripe->coupons->create([
            'amount_off' => $amountOff,
            'currency' => $currency,
            'duration' => 'once',
            'name' => 'Order '.$order->order_number.' '.$suffix,
        ], [
            'idempotency_key' => 'coupon-'.$order->order_id.'-'.$suffix.'-'.$amountOff,
        ]);

        return (string) $coupon->id;
    }

    private function amountFromSession(object $session): ?float
    {
        $amountTotal = $session->amount_total ?? null;

        if ($amountTotal === null) {
            return null;
        }

        $currency = strtolower((string) ($session->currency ?? ''));

        return in_array($currency, self::ZERO_DECIMAL_CURRENCIES, true)
            ? (float) $amountTotal
            : (float) $amountTotal / PaymentConstants::CENTS_MULTIPLIER;
    }
}
