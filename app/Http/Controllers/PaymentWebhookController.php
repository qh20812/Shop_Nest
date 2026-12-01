<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Concerns\HandlesOrderPayments;
use App\Models\CartItem;
use App\Models\Order;
use App\Payments\Gateways\StripeGateway;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\StripeClient;
use Stripe\Webhook;
use Throwable;

class PaymentWebhookController extends Controller
{
    use HandlesOrderPayments;

    public function __construct(private InventoryService $inventoryService) {}

    public function stripe(Request $request)
    {
        $secret = config('services.stripe.webhook_secret');
        $payload = $request->getContent();
        $signature = $request->header('Stripe-Signature');

        try {
            $event = Webhook::constructEvent($payload, $signature, $secret);
        } catch (Throwable $exception) {
            Log::warning('webhooks.stripe.invalid_signature', ['message' => $exception->getMessage()]);

            return response('Invalid', 400);
        }

        $normalizedPayload = json_decode($payload, true) ?? [];

        if ($event->type === 'checkout.session.completed') {
            $session = $event->data->object;
            $orderId = $session->metadata->order_id ?? null;
            $paymentIntent = $session->payment_intent ?? null;
            $this->complete(
                $orderId,
                $paymentIntent,
                $event->id,
                'stripe',
                $normalizedPayload,
                isset($session->amount_total) ? (int) $session->amount_total : null,
                isset($session->currency) ? (string) $session->currency : null,
            );

            return response('OK', 200);
        }

        if ($event->type === 'payment_intent.succeeded') {
            $intent = $event->data->object;
            $orderId = $intent->metadata->order_id ?? null;

            if (! $orderId && $intent->id) {
                try {
                    $sessions = app(StripeClient::class)->checkout->sessions->all([
                        'payment_intent' => $intent->id,
                        'limit' => 1,
                    ]);

                    if (! empty($sessions->data[0]->metadata->order_id)) {
                        $orderId = $sessions->data[0]->metadata->order_id;
                    }
                } catch (Throwable $exception) {
                    Log::warning('webhooks.stripe.lookup_failed', ['message' => $exception->getMessage()]);
                }
            }

            $this->complete(
                $orderId,
                $intent->id ?? null,
                $event->id,
                'stripe',
                $normalizedPayload,
                isset($intent->amount_received) ? (int) $intent->amount_received : null,
                isset($intent->currency) ? (string) $intent->currency : null,
            );

            return response('OK', 200);
        }

        return response('Ignored', 200);
    }

    private function complete(
        ?string $orderId,
        ?string $paymentIntentId,
        string $eventId,
        string $provider,
        array $payload,
        ?int $amountMinor = null,
        ?string $amountCurrency = null,
    ): void {
        $sanitizedOrderId = $this->sanitizeOrderId($orderId);

        if (! $sanitizedOrderId) {
            Log::warning('webhooks.payment.missing_order', [
                'provider' => $provider,
                'event_id' => $eventId,
            ]);

            return;
        }

        DB::transaction(function () use ($sanitizedOrderId, $paymentIntentId, $eventId, $provider, $payload, $amountMinor, $amountCurrency) {
            $order = Order::with('items')->lockForUpdate()->find($sanitizedOrderId);

            if (! $order) {
                Log::warning('webhooks.payment.order_not_found', [
                    'provider' => $provider,
                    'order_id' => $sanitizedOrderId,
                    'event_id' => $eventId,
                ]);

                return;
            }

            if ($this->isDuplicateEvent($provider, $eventId)) {
                Log::info('webhooks.payment.duplicate_event', [
                    'provider' => $provider,
                    'order_id' => $order->order_id,
                    'event_id' => $eventId,
                ]);

                return;
            }

            if ($order->status === OrderStatus::CANCELLED) {
                Log::warning('webhooks.payment.order_cancelled', [
                    'provider' => $provider,
                    'order_id' => $order->order_id,
                    'event_id' => $eventId,
                ]);

                return;
            }

            $wasPaid = $order->payment_status === PaymentStatus::PAID;

            $this->inventoryService->commitReservedForOrder($order);

            $attributes = [
                'status' => 'succeeded',
                'gateway_transaction_id' => $paymentIntentId,
                'gateway_event_id' => $eventId,
                'raw_payload' => $payload,
            ];

            if ($amountMinor !== null && $amountCurrency !== null) {
                $attributes['amount'] = StripeGateway::fromMinorUnits(
                    $amountMinor,
                    $amountCurrency,
                    (string) ($order->currency ?? 'VND'),
                );
                $attributes['currency'] = $order->currency ?? 'VND';
            }

            $this->persistPayment($order, $provider, $attributes);

            if (! $wasPaid && $order->payment_status === PaymentStatus::PAID) {
                CartItem::where('user_id', $order->customer_id)
                    ->whereIn('variant_id', $order->items->pluck('variant_id'))
                    ->delete();
            }

            Log::info('webhooks.payment.completed', [
                'provider' => $provider,
                'order_id' => $order->order_id,
                'event_id' => $eventId,
            ]);
        });
    }
}
