<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Exceptions\InventoryException;
use App\Exceptions\PromotionEligibilityException;
use App\Models\AdministrativeDivision;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Promotion;
use App\Models\PromotionCode;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutPromotionService;
use App\Services\FreeOrderPaymentService;
use App\Services\InventoryService;
use App\Services\PaymentService;
use App\Services\PromotionUsageService;
use App\Services\WalletPaymentService;
use App\Services\WalletService;
use App\Support\Localization;
use App\Support\SellerSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class CheckoutController extends Controller
{
    public function __construct(
        private CartService $cartService,
        private PromotionUsageService $promotionUsageService,
        private InventoryService $inventoryService,
        private CheckoutPromotionService $checkoutPromotion,
        private WalletService $walletService,
        private WalletPaymentService $walletPaymentService,
        private FreeOrderPaymentService $freeOrderPaymentService,
    ) {}

    /**
     * Display the checkout page.
     */
    public function index(): Response
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $locale = app()->getLocale();

        $appliedPromotion = $this->cartService->getActivePromotionDetails($user);
        $promotion = $appliedPromotion['promotion'];
        $promotionCode = $appliedPromotion['code'];
        $addressPayload = $this->buildAddressPayload($user);

        $cartItems = CartItem::with(['variant.product.images'])
            ->where('user_id', $user->id)
            ->get();

        if ($cartItems->isEmpty()) {
            return Inertia::render('Customer/Checkout', [
                'cartItems' => [],
                'subtotal' => 0,
                'shipping' => 0,
                'discount' => 0,
                'total' => 0,
                'addresses' => $addressPayload,
                'promotion' => null,
                'paymentMethods' => PaymentService::list(),
                'wallet' => $this->walletPayload($user),
                'promotionOptions' => [],
                'promotionIneligible' => [],
            ]);
        }

        $cartItems = $cartItems
            ->filter(fn (CartItem $item) => $item->variant
                && $item->variant->product
                && $item->variant->product->is_active
                && $item->variant->product->status === ProductStatus::PUBLISHED)
            ->values();

        if ($cartItems->isEmpty()) {
            Log::warning('checkout.index.empty_after_filter', ['user_id' => $user->id]);

            return Inertia::render('Customer/Checkout', [
                'cartItems' => [],
                'subtotal' => 0,
                'shipping' => 0,
                'discount' => 0,
                'total' => 0,
                'addresses' => $addressPayload,
                'promotion' => null,
                'paymentMethods' => PaymentService::list(),
                'wallet' => $this->walletPayload($user),
                'promotionOptions' => [],
                'promotionIneligible' => [],
            ]);
        }

        $subtotal = $cartItems->sum(function (CartItem $item) use ($locale) {
            $variant = $item->variant;
            $unitPrice = Localization::resolveNumber($variant->discount_price ?? $variant->price, $locale);

            return $item->quantity * $unitPrice;
        });

        $shipping = $this->calculateShippingFee($subtotal);
        $options = $this->checkoutPromotion->options($cartItems, $user, $subtotal, $shipping);
        $autoApplied = false;

        if ($promotion) {
            $evaluation = $this->checkoutPromotion->evaluate($promotion, $cartItems, $user, $subtotal, $shipping);

            if (! $evaluation['eligible']) {
                $this->cartService->removePromotion($user, false);
                $promotion = null;
                $promotionCode = null;
            }
        }

        if (! $promotion && ! $this->cartService->isPromotionOptedOut($user)) {
            $bestId = $this->checkoutPromotion->bestEligible($options);

            if ($bestId !== null) {
                $bestPromotion = $this->checkoutPromotion->findPublicById($bestId);

                if ($bestPromotion) {
                    $this->cartService->rememberPromotion($user, $bestPromotion);
                    $promotion = $bestPromotion;
                    $promotionCode = null;
                    $autoApplied = true;
                }
            }
        }

        $discount = $promotion
            ? $this->checkoutPromotion->calculateDiscount($promotion, $cartItems, $subtotal, $shipping)
            : 0.0;
        $total = max(0, $subtotal + $shipping - $discount);

        $formattedCartItems = $cartItems->map(function (CartItem $item) use ($locale) {
            $variant = $item->variant;
            $product = $variant->product;
            $unitPrice = Localization::resolveNumber($variant->discount_price ?? $variant->price, $locale);
            $productName = Localization::resolveField($product->name ?? '', $locale, 'Product');

            return [
                'id' => (int) $item->getKey(),
                'product_name' => $productName,
                'quantity' => (int) $item->quantity,
                'price' => $unitPrice, // Effective price (discount_price if available, otherwise price)
                'discount_price' => $variant->discount_price !== null
                    ? Localization::resolveNumber($variant->discount_price, $locale)
                    : null,
                'total_price' => $item->quantity * $unitPrice,
                'variant' => [
                    'id' => (int) $variant->getKey(),
                    'sku' => $variant->sku,
                    'size' => $variant->size ?? null,
                    'color' => $variant->color ?? null,
                    'price' => Localization::resolveNumber($variant->price, $locale),
                    'discount_price' => $variant->discount_price !== null
                        ? Localization::resolveNumber($variant->discount_price, $locale)
                        : null,
                    'product' => [
                        'id' => (int) $product->id,
                        'name' => $productName,
                        'slug' => $product->slug,
                        'images' => $product->images->map(function ($image) {
                            return [
                                'id' => (int) $image->id,
                                'image_path' => $image->image_path,
                                'image_url' => $image->image_url,
                            ];
                        })->values()->all(),
                    ],
                ],
            ];
        });

        return Inertia::render('Customer/Checkout', [
            'cartItems' => $formattedCartItems,
            'subtotal' => round($subtotal, 2),
            'shipping' => round($shipping, 2),
            'discount' => round($discount, 2),
            'total' => round($total, 2),
            'addresses' => $addressPayload,
            'promotion' => $this->buildPromotionPayload($promotion, $promotionCode, $discount, $autoApplied),
            'promotionOptions' => $options['eligible'],
            'promotionIneligible' => $options['ineligible'],
            'paymentMethods' => PaymentService::list(),
            'wallet' => $this->walletPayload($user),
            'customer' => [
                'name' => $user->full_name,
                'phone' => $user->phone_number,
            ],
        ]);
    }

    /**
     * @return array{balance: float, status: string, currency: string}
     */
    private function walletPayload(User $user): array
    {
        $wallet = $this->walletService->forUser($user->id);

        return [
            'balance' => (float) $wallet->balance,
            'status' => $wallet->status,
            'currency' => $wallet->currency,
        ];
    }

    /**
     * Process the checkout and create a new order (VND only).
     */
    public function store(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $locale = app()->getLocale();

        $data = $request->validate([
            'provider' => ['required', 'string', Rule::in(['stripe', 'cod', 'wallet'])],
            'address_id' => ['required', 'integer', 'exists:user_addresses,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $address = $user->addresses()->where('id', $data['address_id'])->first();

        if (! $address) {
            return response()->json([
                'success' => false,
                'message' => 'The selected address is not available.',
            ], 422);
        }

        $cartItems = CartItem::with('variant.product')
            ->where('user_id', $user->id)
            ->get();

        if ($cartItems->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Your cart is empty.',
            ], 400);
        }

        $cartItems = $cartItems
            ->filter(fn (CartItem $item) => $item->variant
                && $item->variant->product
                && $item->variant->product->is_active
                && $item->variant->product->status === ProductStatus::PUBLISHED)
            ->values();

        if ($cartItems->isEmpty()) {
            Log::warning('checkout.store.empty_after_filter', ['user_id' => $user->id]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to process cart items. Please refresh and try again.',
            ], 400);
        }

        $appliedPromotion = $this->cartService->getActivePromotionDetails($user);
        $promotion = $appliedPromotion['promotion'];
        $promotionCode = $appliedPromotion['code'];

        $subtotal = $cartItems->sum(function (CartItem $item) use ($locale) {
            $variant = $item->variant;
            $unitPrice = Localization::resolveNumber($variant->discount_price ?? $variant->price, $locale);

            return $item->quantity * $unitPrice;
        });

        $shippingFee = $this->calculateShippingFee($subtotal);

        if ($promotion) {
            $evaluation = $this->checkoutPromotion->evaluate($promotion, $cartItems, $user, $subtotal, $shippingFee);

            if (! $evaluation['eligible']) {
                $this->cartService->removePromotion($user, false);
                $promotion = null;
                $promotionCode = null;
            }
        }

        $discountAmount = $promotion
            ? $this->checkoutPromotion->calculateDiscount($promotion, $cartItems, $subtotal, $shippingFee)
            : 0.0;
        $totalAmount = max(0, $subtotal + $shippingFee - $discountAmount);

        $discountShares = SellerSnapshot::allocateDiscount(
            $cartItems->map(fn (CartItem $item) => [
                'key' => $item->cart_item_id,
                'subtotal' => $item->quantity * Localization::resolveNumber(
                    $item->variant->discount_price ?? $item->variant->price,
                    $locale
                ),
            ])->values()->all(),
            (float) $discountAmount,
            (float) $subtotal,
        );

        DB::beginTransaction();

        try {
            $order = Order::create([
                'customer_id' => $user->id,
                'order_number' => $this->generateOrderNumber(),
                'sub_total' => $subtotal,
                'shipping_fee' => $shippingFee,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
                'currency' => 'VND',
                'exchange_rate' => 1,
                'total_amount_base' => $totalAmount,
                'status' => OrderStatus::PENDING_CONFIRMATION,
                'payment_method' => match ($data['provider']) {
                    'cod' => 1,
                    'wallet' => 4,
                    default => 3,
                },
                'payment_status' => PaymentStatus::UNPAID,
                'shipping_address_id' => $address->id,
                'notes' => isset($data['notes']) ? trim($data['notes']) : null,
            ]);

            foreach ($cartItems as $cartItem) {
                $variant = $cartItem->variant;
                $unitPrice = Localization::resolveNumber($variant->discount_price ?? $variant->price, $locale);
                $lineTotal = $unitPrice * $cartItem->quantity;
                $snapshot = SellerSnapshot::forVariant($variant);

                $order->items()->create([
                    'seller_id' => $snapshot['seller_id'],
                    'commission_rate' => $snapshot['commission_rate'],
                    'discount_share' => $discountShares[$cartItem->cart_item_id] ?? 0,
                    'variant_id' => $variant->getKey(),
                    'quantity' => $cartItem->quantity,
                    'unit_price' => $unitPrice,
                    'total_price' => $lineTotal,
                    'original_currency' => 'VND',
                    'original_unit_price' => $unitPrice,
                    'original_total_price' => $lineTotal,
                ]);
            }

            if ($promotion && $discountAmount > 0) {
                $order->promotions()->syncWithoutDetaching([
                    $promotion->promotion_id => [
                        'promotion_code_id' => $promotionCode?->promotion_code_id,
                        'discount_applied' => $discountAmount,
                    ],
                ]);

                $this->promotionUsageService->recordForOrder($order);
            }

            $this->inventoryService->reserveForOrder($order);

            DB::commit();
        } catch (InventoryException $exception) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        } catch (\Throwable $exception) {
            DB::rollBack();

            Log::error('checkout.store.failed', [
                'user_id' => $user->id,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create order. Please try again.',
            ], 500);
        }

        if ((float) $order->total_amount <= 0) {
            try {
                $this->freeOrderPaymentService->pay($order);

                $this->cartService->removePromotion($user, false);
                session()->forget('applied_promotion');
                CartItem::where('user_id', $user->id)->delete();
            } catch (\Throwable $exception) {
                Log::error('checkout.store.free_order_failed', [
                    'user_id' => $user->id,
                    'order_id' => $order->order_id,
                    'error' => $exception->getMessage(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Failed to confirm the order. Please try again.',
                ], 500);
            }

            return response()->json([
                'success' => true,
                'order_id' => $order->order_id,
                'redirect_url' => route('user.orders.show', $order->order_id),
                'message' => __('Order confirmed without payment.'),
            ]);
        }

        if ($data['provider'] === 'wallet') {
            try {
                $this->walletPaymentService->pay($order, $user);
            } catch (InvalidArgumentException $exception) {
                $order->update([
                    'status' => OrderStatus::CANCELLED,
                    'payment_status' => PaymentStatus::FAILED,
                ]);
                $this->inventoryService->handleOrderRelease($order);

                return response()->json([
                    'success' => false,
                    'message' => $exception->getMessage(),
                ], 422);
            }

            try {
                $this->cartService->removePromotion($user, false);
                session()->forget('applied_promotion');
                CartItem::where('user_id', $user->id)->delete();
            } catch (\Throwable $exception) {
                // The order is already paid; a cart cleanup failure must not
                // turn a successful payment into an error response.
                Log::warning('checkout.store.wallet_cleanup_failed', [
                    'user_id' => $user->id,
                    'order_id' => $order->order_id,
                    'error' => $exception->getMessage(),
                ]);
            }

            return response()->json([
                'success' => true,
                'order_id' => $order->order_id,
                'redirect_url' => route('user.orders.show', $order->order_id),
                'message' => __('Payment completed with your wallet.'),
            ]);
        }

        if ($data['provider'] === 'cod') {
            // COD has no external redirect: commit stock now and clear the cart.
            $this->inventoryService->commitReservedForOrder($order);
            $this->cartService->removePromotion($user, false);
            session()->forget('applied_promotion');
            CartItem::where('user_id', $user->id)->delete();
        }

        if (! in_array($data['provider'], ['stripe', 'cod', 'wallet'], true)) {
            Log::warning('checkout.store.invalid_provider', [
                'user_id' => $user->id,
                'provider' => $data['provider'],
            ]);

            return response()->json([
                'success' => false,
                'message' => __('Invalid payment provider selected.'),
            ], 422);
        }

        // Resolving the gateway can fail for configuration reasons (for example
        // an empty Stripe API key throws Stripe\Exception\InvalidArgumentException,
        // which is NOT a PHP InvalidArgumentException). Both steps live in the
        // same catch so a misconfiguration returns a friendly 502 instead of a
        // bare 500 "Server Error".
        try {
            $gateway = PaymentService::make($data['provider']);
            $paymentUrl = $gateway->createPayment($order);
        } catch (\Throwable $exception) {
            Log::error('checkout.store.payment_init_failed', [
                'user_id' => $user->id,
                'order_id' => $order->order_id,
                'provider' => $data['provider'],
                'error' => $exception->getMessage(),
            ]);

            $order->update([
                'status' => OrderStatus::CANCELLED,
                'payment_status' => PaymentStatus::FAILED,
            ]);
            $this->inventoryService->handleOrderRelease($order);

            return response()->json([
                'success' => false,
                'message' => __('Unable to initiate payment. Please try again.'),
            ], 502);
        }

        return response()->json([
            'success' => true,
            'order_id' => $order->order_id,
            'payment_url' => $paymentUrl,
            'message' => 'Redirecting to payment gateway...',
        ]);
    }

    /**
     * Calculate shipping fee based on subtotal.
     */
    private function calculateShippingFee(float $subtotal): float
    {
        if ($subtotal >= 1_000_000) {
            return 0.0;
        }

        return 30_000.0;
    }

    /**
     * Generate a unique order number.
     */
    private function generateOrderNumber(): string
    {
        return 'ORD-'.date('Ymd').'-'.strtoupper(substr(uniqid(), -6));
    }

    private function buildAddressPayload(User $user): array
    {
        return $user->addresses()
            ->with(['province', 'district', 'ward'])
            ->orderBy('is_default', 'desc')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($address) {
                $locale = app()->getLocale();

                return [
                    'id' => $address->id,
                    'name' => $address->full_name ?? 'Recipient',
                    'phone' => $address->phone_number ?? '',
                    'address' => $address->street_address ?? '',
                    'province' => Localization::resolveField($address->province->name ?? '', $locale, ''),
                    'district' => Localization::resolveField($address->district->name ?? '', $locale, ''),
                    'ward' => Localization::resolveField($address->ward->name ?? '', $locale, ''),
                    'province_id' => $address->province_id,
                    'district_id' => $address->district_id,
                    'ward_id' => $address->ward_id,
                    'is_default' => (bool) $address->is_default,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildPromotionPayload(?Promotion $promotion, ?PromotionCode $promotionCode, float $discount, bool $autoApplied = false): ?array
    {
        if (! $promotion) {
            return null;
        }

        return $this->checkoutPromotion->appliedPayload($promotion, $promotionCode, $discount, $autoApplied);
    }

    /**
     * Return the public promotions for the current checkout context.
     */
    public function getAvailablePromotions(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $isBuyNow = $request->filled('order_id');

        if ($isBuyNow) {
            $order = Order::with('items.variant.product')->findOrFail((int) $request->input('order_id'));

            if ((int) $order->customer_id !== (int) $user->id) {
                abort(403);
            }

            $items = $order->items;
            $subtotal = (float) $order->sub_total;
            $shipping = (float) $order->shipping_fee;
        } else {
            $items = CartItem::with('variant.product')
                ->where('user_id', $user->id)
                ->get();
            $subtotal = $this->checkoutPromotion->subtotal($items);
            $shipping = $this->calculateShippingFee($subtotal);
        }

        $options = $this->checkoutPromotion->options($items, $user, $subtotal, $shipping);

        return response()->json([
            'available_promotions' => $options['eligible'],
            'ineligible_promotions' => $options['ineligible'],
            'current_subtotal' => round($subtotal, 2),
        ]);
    }

    /**
     * Apply a public promotion, or a private code, to the cart or a buy-now order.
     */
    public function applyPromotion(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $data = $request->validate([
            'promotion_id' => ['nullable', 'integer'],
            'code' => ['nullable', 'string', 'max:50'],
            'order_id' => ['nullable', 'integer'],
        ]);

        $promotionId = isset($data['promotion_id']) ? (int) $data['promotion_id'] : 0;
        $code = isset($data['code']) ? strtoupper(trim((string) $data['code'])) : '';

        if ($promotionId <= 0 && $code === '') {
            return response()->json([
                'success' => false,
                'reason' => 'missing_selection',
                'message' => 'Choose a promotion or enter a code.',
            ], 422);
        }

        if (! empty($data['order_id'])) {
            return $this->applyPromotionToOrder($user, (int) $data['order_id'], $promotionId, $code);
        }

        $cartItems = CartItem::with('variant.product')
            ->where('user_id', $user->id)
            ->get();

        if ($cartItems->isEmpty()) {
            return response()->json([
                'success' => false,
                'reason' => 'empty_cart',
                'message' => 'Your cart is empty.',
            ], 422);
        }

        $subtotal = $this->checkoutPromotion->subtotal($cartItems);
        $shipping = $this->calculateShippingFee($subtotal);

        try {
            if ($code !== '') {
                $promotionCode = PromotionCode::where('code', $code)->first();

                if (! $promotionCode || ! $promotionCode->is_active) {
                    throw new PromotionEligibilityException('unavailable');
                }

                if ($promotionCode->usage_limit !== null && (int) $promotionCode->used_count >= (int) $promotionCode->usage_limit) {
                    throw new PromotionEligibilityException('usage_limit');
                }

                $promotion = $promotionCode->promotion;

                if (! $promotion) {
                    throw new PromotionEligibilityException('unavailable');
                }
            } else {
                $promotion = $this->checkoutPromotion->findPublicById($promotionId);
                $promotionCode = null;

                if (! $promotion) {
                    throw new PromotionEligibilityException('unavailable');
                }
            }

            $evaluation = $this->checkoutPromotion->evaluate($promotion, $cartItems, $user, $subtotal, $shipping);

            if (! $evaluation['eligible']) {
                throw new PromotionEligibilityException($evaluation['reason'] ?? 'unavailable');
            }

            $this->cartService->rememberPromotion($user, $promotion, $promotionCode);
        } catch (PromotionEligibilityException $exception) {
            return response()->json([
                'success' => false,
                'reason' => $exception->reason,
                'message' => $exception->getMessage(),
            ], 422);
        }

        $details = $this->cartService->getActivePromotionDetails($user);
        $applied = $details['promotion'];

        if (! $applied) {
            return response()->json([
                'success' => false,
                'reason' => 'unavailable',
                'message' => 'This promotion is not available for this order.',
            ], 422);
        }

        $discount = $this->checkoutPromotion->calculateDiscount($applied, $cartItems, $subtotal, $shipping);

        return response()->json([
            'success' => true,
            'promotion' => $this->buildPromotionPayload($applied, $details['code'], $discount),
            'discount' => round($discount, 2),
            'total' => round(max(0, $subtotal + $shipping - $discount), 2),
        ]);
    }

    public function removePromotion(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $data = $request->validate([
            'order_id' => ['nullable', 'integer'],
        ]);

        if (! empty($data['order_id'])) {
            $order = Order::where('order_id', (int) $data['order_id'])
                ->where('customer_id', $user->id)
                ->where('status', OrderStatus::PENDING_CONFIRMATION)
                ->firstOrFail();

            $this->checkoutPromotion->clearOrderPromotion($order);
            $this->checkoutPromotion->markOrderOptedOut((int) $order->order_id);

            return response()->json([
                'success' => true,
                'discount' => 0,
                'total' => round((float) $order->fresh()->total_amount, 2),
            ]);
        }

        $this->cartService->removePromotion($user);

        $cartItems = CartItem::with('variant.product')
            ->where('user_id', $user->id)
            ->get();
        $subtotal = $this->checkoutPromotion->subtotal($cartItems);
        $shipping = $this->calculateShippingFee($subtotal);

        return response()->json([
            'success' => true,
            'discount' => 0,
            'total' => round($subtotal + $shipping, 2),
        ]);
    }

    private function applyPromotionToOrder(User $user, int $orderId, int $promotionId, string $code): JsonResponse
    {
        $order = Order::with('items.variant.product')
            ->where('order_id', $orderId)
            ->where('customer_id', $user->id)
            ->where('status', OrderStatus::PENDING_CONFIRMATION)
            ->firstOrFail();

        $subtotal = (float) $order->sub_total;
        $shipping = (float) $order->shipping_fee;

        try {
            if ($code !== '') {
                $promotionCode = PromotionCode::where('code', $code)
                    ->where('is_active', true)
                    ->first();

                if (! $promotionCode) {
                    throw new PromotionEligibilityException('unavailable');
                }

                $promotion = $promotionCode->promotion;

                if (! $promotion) {
                    throw new PromotionEligibilityException('unavailable');
                }
            } else {
                $promotion = $this->checkoutPromotion->findPublicById($promotionId);
                $promotionCode = null;

                if (! $promotion) {
                    throw new PromotionEligibilityException('unavailable');
                }
            }

            $evaluation = $this->checkoutPromotion->evaluate($promotion, $order->items, $user, $subtotal, $shipping);

            if (! $evaluation['eligible']) {
                throw new PromotionEligibilityException($evaluation['reason'] ?? 'unavailable');
            }

            $this->checkoutPromotion->applyToOrder($order, $promotion, $promotionCode, $evaluation['discount']);
            $this->checkoutPromotion->markOrderOptedOut($orderId, false);
        } catch (PromotionEligibilityException $exception) {
            return response()->json([
                'success' => false,
                'reason' => $exception->reason,
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'promotion' => $this->checkoutPromotion->appliedPayload($promotion, $promotionCode, $evaluation['discount']),
            'discount' => round($evaluation['discount'], 2),
            'total' => round((float) $order->fresh()->total_amount, 2),
        ]);
    }

    /**
     * Get provinces (level 1)
     */
    public function getProvinces()
    {
        $provinces = AdministrativeDivision::where('level', 1)
            ->orderBy('name->vi')
            ->get(['id', 'name', 'code']);

        return response()->json([
            'success' => true,
            'data' => $provinces->map(function ($province) {
                return [
                    'id' => $province->id,
                    'name' => $province->name['vi'] ?? $province->name,
                    'code' => $province->code,
                ];
            }),
        ]);
    }

    /**
     * Get districts by province ID (level 2)
     */
    public function getDistricts($provinceId)
    {
        $districts = AdministrativeDivision::where('parent_id', $provinceId)
            ->where('level', 2)
            ->orderBy('name->vi')
            ->get(['id', 'name', 'code']);

        return response()->json([
            'success' => true,
            'data' => $districts->map(function ($district) {
                return [
                    'id' => $district->id,
                    'name' => $district->name['vi'] ?? $district->name,
                    'code' => $district->code,
                ];
            }),
        ]);
    }

    /**
     * Get wards by district ID (level 3)
     */
    public function getWards($districtId)
    {
        $wards = AdministrativeDivision::where('parent_id', $districtId)
            ->where('level', 3)
            ->orderBy('name->vi')
            ->get(['id', 'name', 'code']);

        return response()->json([
            'success' => true,
            'data' => $wards->map(function ($ward) {
                return [
                    'id' => $ward->id,
                    'name' => $ward->name['vi'] ?? $ward->name,
                    'code' => $ward->code,
                ];
            }),
        ]);
    }
}
