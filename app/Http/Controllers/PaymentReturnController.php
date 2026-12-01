<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Concerns\HandlesOrderPayments;
use App\Http\Requests\PaymentReturnRequest;
use App\Models\Order;
use App\Services\CartService;
use App\Services\ExchangeRateService;
use App\Services\InventoryService;
use App\Services\PaymentService;
use App\Support\Localization;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PaymentReturnController extends Controller
{
    use HandlesOrderPayments;

    public function __construct(private CartService $cartService, private InventoryService $inventoryService) {}

    public function handle(PaymentReturnRequest $request, string $provider): Response
    {
        try {
            $gateway = PaymentService::make($provider);
        } catch (Throwable $exception) {
            Log::error('payment_return.unsupported_provider', [
                'provider' => $provider,
                'message' => $exception->getMessage(),
            ]);

            return Inertia::render('Customer/PaymentResult', [
                'provider' => $provider,
                'status' => 'failed',
                'message' => 'Unsupported payment provider.',
            ]);
        }

        $payload = $request->all();
        $result = $gateway->handleReturn($payload);

        $orderId = $result['order_id']
            ?? $request->query('order_id')
            ?? $request->input('orderId')
            ?? null;

        $sanitizedOrderId = $this->sanitizeOrderId($orderId);
        $status = $result['status'] ?? 'failed';
        $shouldClearCart = false;

        $processedOrder = null;

        if ($sanitizedOrderId) {
            try {
                DB::transaction(function () use ($sanitizedOrderId, $provider, $payload, $result, $status, &$shouldClearCart, &$processedOrder) {
                    $order = Order::lockForUpdate()->find($sanitizedOrderId);

                    if (! $order) {
                        Log::warning('payment_return.order_not_found', [
                            'provider' => $provider,
                            'order_id' => $sanitizedOrderId,
                        ]);

                        return;
                    }

                    $eventId = $result['event_id'] ?? null;

                    if ($this->isDuplicateEvent($provider, $eventId)) {
                        Log::info('payment_return.duplicate_event', [
                            'provider' => $provider,
                            'order_id' => $order->order_id,
                            'event_id' => $eventId,
                        ]);

                        return;
                    }

                    if ($order->status === OrderStatus::CANCELLED && $order->payment_status !== PaymentStatus::PAID) {
                        Log::warning('payment_return.order_cancelled', [
                            'provider' => $provider,
                            'order_id' => $order->order_id,
                            'status' => $status,
                        ]);

                        return;
                    }

                    $wasPaid = $order->payment_status === PaymentStatus::PAID;

                    $paidAmount = $result['amount'] ?? null;
                    $paidCurrency = $result['currency'] ?? null;

                    if ($paidAmount !== null && $paidCurrency !== null
                        && strtoupper((string) $paidCurrency) !== strtoupper((string) ($order->currency ?? 'VND'))) {
                        $paidAmount = ExchangeRateService::convert(
                            (float) $paidAmount,
                            (string) $paidCurrency,
                            (string) ($order->currency ?? 'VND'),
                        );
                        $paidCurrency = $order->currency;
                    }

                    $this->persistPayment($order, $provider, [
                        'status' => $status,
                        'gateway_transaction_id' => $result['transaction_id'] ?? null,
                        'gateway_event_id' => $eventId,
                        'raw_payload' => $payload,
                        'amount' => $paidAmount,
                        'currency' => $paidCurrency,
                    ]);

                    $isNowPaid = $order->payment_status === PaymentStatus::PAID;
                    $shouldClearCart = $isNowPaid;

                    if ($isNowPaid) {
                        $this->inventoryService->commitReservedForOrder($order);
                    }

                    if (! $isNowPaid && in_array($status, ['failed', 'canceled', 'cancelled'], true)) {
                        $order->update([
                            'status' => OrderStatus::CANCELLED,
                            'payment_status' => PaymentStatus::FAILED,
                        ]);
                        $this->inventoryService->handleOrderRelease($order);

                        if ($wasPaid) {
                            // Only a previously paid order needs a refund record.
                            $order->transactions()->create([
                                'type' => 'refund',
                                'amount' => $order->total_amount,
                                'currency' => $order->currency ?? 'VND',
                                'gateway' => $provider,
                                'gateway_transaction_id' => $result['transaction_id'] ?? null,
                                'gateway_event_id' => $eventId,
                                'status' => 'completed',
                                'raw_payload' => $payload,
                            ]);
                        }
                    }

                    $processedOrder = $order->fresh('items.variant.product');

                    Log::info('payment_return.processed', [
                        'provider' => $provider,
                        'order_id' => $order->order_id,
                        'status' => $status,
                    ]);
                });
            } catch (Throwable $exception) {
                Log::error('payment_return.transaction_failed', [
                    'provider' => $provider,
                    'order_id' => $sanitizedOrderId,
                    'message' => $exception->getMessage(),
                    'trace' => $exception->getTraceAsString(),
                ]);
            }
        } else {
            Log::warning('payment_return.invalid_order_id', [
                'provider' => $provider,
                'raw_order_id' => $orderId,
            ]);
        }

        if ($shouldClearCart) {
            Log::info('payment_return.clearing_cart', [
                'user_id' => Auth::id(),
                'provider' => $provider,
                'order_id' => $sanitizedOrderId,
            ]);

            $this->cartService->clearCart(Auth::user());
            $this->cartService->removePromotion(Auth::user());

            session()->forget('applied_promotion');
        }

        $orderPayload = null;

        if ($processedOrder) {
            $locale = app()->getLocale();

            $orderPayload = [
                'id' => $processedOrder->order_id,
                'reference' => $processedOrder->order_number ?? null,
                'code' => $processedOrder->order_number ?? null,
                'total' => Localization::resolveNumber($processedOrder->total_amount ?? $processedOrder->total, $locale),
                'total_amount' => Localization::resolveNumber($processedOrder->total_amount ?? $processedOrder->total, $locale),
                'currency' => $processedOrder->currency ?? 'VND',
                'payment_method' => $processedOrder->payment_method ?? null,
                'created_at' => $processedOrder->created_at?->toDateTimeString() ?? null,
                'items' => $processedOrder->items->map(function ($item) use ($locale) {
                    $variant = $item->variant;
                    $product = $variant?->product;

                    return [
                        'id' => $item->order_item_id ?? null,
                        'product_name' => $product ? Localization::resolveField($product->name ?? '', $locale, '') : null,
                        'quantity' => (int) $item->quantity,
                        'unit_price' => Localization::resolveNumber($item->unit_price ?? 0, $locale),
                        'total_price' => Localization::resolveNumber($item->total_price ?? 0, $locale),
                    ];
                })->values()->all(),
            ];
        } elseif ($sanitizedOrderId) {
            // As a fallback (for idempotent returns or early returns), try to load the order
            // even if it wasn't freshly processed in this event. This allows the UI to still
            // display the order totals and items when available.
            $maybeOrder = Order::with(['items.variant.product'])->find($sanitizedOrderId);

            if ($maybeOrder) {
                $locale = app()->getLocale();

                $orderPayload = [
                    'id' => $maybeOrder->order_id,
                    'reference' => $maybeOrder->order_number ?? null,
                    'code' => $maybeOrder->order_number ?? null,
                    'total' => Localization::resolveNumber($maybeOrder->total_amount ?? $maybeOrder->total, $locale),
                    'total_amount' => Localization::resolveNumber($maybeOrder->total_amount ?? $maybeOrder->total, $locale),
                    'currency' => $maybeOrder->currency ?? 'VND',
                    'payment_method' => $maybeOrder->payment_method ?? null,
                    'created_at' => $maybeOrder->created_at?->toDateTimeString() ?? null,
                    'items' => $maybeOrder->items->map(function ($item) use ($locale) {
                        $variant = $item->variant;
                        $product = $variant?->product;

                        return [
                            'id' => $item->order_item_id ?? null,
                            'product_name' => $product ? Localization::resolveField($product->name ?? '', $locale, '') : null,
                            'quantity' => (int) $item->quantity,
                            'unit_price' => Localization::resolveNumber($item->unit_price ?? 0, $locale),
                            'total_price' => Localization::resolveNumber($item->total_price ?? 0, $locale),
                        ];
                    })->values()->all(),
                ];
            }
        }

        return Inertia::render('Customer/PaymentResult', [
            'provider' => $provider,
            'status' => $status,
            'message' => $result['message'] ?? '',
            'order' => $orderPayload,
        ]);
    }
}
