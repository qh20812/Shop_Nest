<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Exceptions\CartException;
use App\Exceptions\InventoryException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\Review;
use App\Models\User;
use App\Models\UserAddress;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class DetailController extends Controller
{
    public function __construct(
        private CartService $cartService,
        private InventoryService $inventoryService,
        private CheckoutPromotionService $checkoutPromotion,
        private PromotionUsageService $promotionUsageService,
        private WalletService $walletService,
        private WalletPaymentService $walletPaymentService,
        private FreeOrderPaymentService $freeOrderPaymentService,
    ) {}

    public function show(Request $request, int $productId): Response
    {
        $locale = app()->getLocale();

        $productBase = Cache::remember(
            "product_detail_{$productId}_{$locale}",
            300, // Reduced from 1800 to 300 seconds (5 minutes)
            function () use ($productId, $locale) {
                $product = $this->buildProductQuery($productId)->first();

                if (! $product) {
                    abort(404);
                }

                return $this->transformProduct($product, $locale);
            }
        );

        $productPayload = $productBase;
        $ratingSummary = $this->calculateRatingSummary($productId);
        $soldCount = $this->calculateSoldCount($productId);

        $relatedProducts = Cache::remember(
            "product_detail_related_{$productId}_{$locale}",
            900,
            function () use ($productId, $productPayload, $locale) {
                $categoryId = $productPayload['category']['id'] ?? null;
                $brandId = $productPayload['brand']['id'] ?? null;

                return $this->resolveRelatedProducts($productId, $categoryId, $brandId, $locale);
            }
        );

        $reviews = $this->buildReviewsPayload($request, $productId);

        $user = Auth::user();
        $cartItems = $this->cartService->getCartItems($user);

        return Inertia::render('Customer/ProductDetail', [
            'product' => $productPayload,
            'reviews' => $reviews,
            'rating' => $ratingSummary,
            'sold_count' => $soldCount,
            'relatedProducts' => $relatedProducts,
            'cartItems' => $cartItems->values()->all(),
            'user' => $user ? [
                'id' => $user->id,
                'username' => $user->username,
                'email' => $user->email,
                'avatar' => $user->avatar,
            ] : null,
        ]);
    }

    public function addToCart(Request $request, int $productId)
    {
        // Require authentication for Add to Cart
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'message' => 'Vui lòng đăng nhập để thêm sản phẩm vào giỏ hàng.',
                'redirect' => route('login'),
                'action' => 'login_required',
            ]);
        }

        $product = $this->findPublishedProduct($productId);

        $data = $request->validate([
            'variant_id' => [
                'required',
                'integer',
                Rule::exists('product_variants', 'variant_id')->where(function (QueryBuilder $query) use ($product) {
                    $query->where('product_id', $product->product_id)->whereNull('deleted_at');
                }),
            ],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        try {
            $variant = ProductVariant::where('product_id', $product->product_id)
                ->where('variant_id', $data['variant_id'])
                ->whereNull('deleted_at')
                ->first();

            if (! $variant) {
                return response()->json([
                    'success' => false,
                    'message' => 'Biến thể không hợp lệ.',
                ], 422);
            }

            $user = Auth::user();

            $this->cartService->addItem($user, (int) $variant->variant_id, (int) $data['quantity']);

            $cartCount = $this->cartService->getCartItems($user)->count();

            return response()->json([
                'success' => true,
                'message' => 'Đã thêm sản phẩm vào giỏ hàng.',
                'cartCount' => $cartCount,
            ]);
        } catch (CartException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        } catch (\Throwable $exception) {
            Log::error('DetailController@addToCart failed', [
                'product_id' => $productId,
                'variant_id' => $data['variant_id'] ?? null,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Không thể thêm sản phẩm vào giỏ hàng lúc này.',
            ], 500);
        }
    }

    /**
     * Buy Now: Create order directly without adding to cart
     */
    public function buyNow(Request $request, int $productId)
    {
        Log::info('DetailController@buyNow start', [
            'product_id' => $productId,
            'user_id' => Auth::id(),
            'request_data' => $request->all(),
        ]);

        // Require authentication for Buy Now
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'message' => 'Vui lòng đăng nhập để tiếp tục mua hàng.',
                'redirect' => route('login'),
                'action' => 'login_required',
            ]);
        }

        $user = Auth::user();
        $product = $this->findPublishedProduct($productId);

        $data = $request->validate([
            'variant_id' => [
                'required',
                'integer',
                Rule::exists('product_variants', 'variant_id')->where(function (QueryBuilder $query) use ($product) {
                    $query->where('product_id', $product->product_id)->whereNull('deleted_at');
                }),
            ],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'provider' => ['nullable', 'string', 'in:stripe,cod'],
        ]);

        try {
            // Get the variant
            $variant = ProductVariant::where('product_id', $product->product_id)
                ->where('variant_id', $data['variant_id'])
                ->whereNull('deleted_at')
                ->first();

            if (! $variant) {
                return response()->json([
                    'success' => false,
                    'message' => 'Biến thể không hợp lệ.',
                ], 422);
            }

            // Check stock availability
            if ($variant->stock_quantity < $data['quantity']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không đủ số lượng trong kho.',
                ], 422);
            }

            // Create order directly (without cart)
            DB::beginTransaction();

            try {
                $unitPrice = (float) ($variant->discount_price ?? $variant->price);
                $subtotal = $unitPrice * $data['quantity'];
                $shippingFee = $this->calculateShippingFee($subtotal);
                $totalAmount = max(0, $subtotal + $shippingFee);

                $order = Order::create([
                    'customer_id' => $user->id,
                    'order_number' => 'ORD-'.date('Ymd').'-'.strtoupper(substr(uniqid(), -6)),
                    'sub_total' => $subtotal,
                    'shipping_fee' => $shippingFee,
                    'discount_amount' => 0,
                    'total_amount' => $totalAmount,
                    'currency' => 'VND',
                    'exchange_rate' => 1.0,
                    'total_amount_base' => $totalAmount,
                    'status' => OrderStatus::PENDING_CONFIRMATION,
                    'payment_method' => 3,
                    'payment_status' => PaymentStatus::UNPAID,
                    'notes' => 'Mua ngay từ trang chi tiết sản phẩm',
                ]);

                $snapshot = SellerSnapshot::forVariant($variant);

                $order->items()->create([
                    'seller_id' => $snapshot['seller_id'],
                    'commission_rate' => $snapshot['commission_rate'],
                    'discount_share' => 0,
                    'variant_id' => $variant->variant_id,
                    'quantity' => $data['quantity'],
                    'unit_price' => $unitPrice,
                    'total_price' => $subtotal,
                    'original_currency' => 'VND',
                    'original_unit_price' => $unitPrice,
                    'original_total_price' => $subtotal,
                ]);

                $this->inventoryService->reserveForOrder($order);

                DB::commit();

                Log::info('DetailController@buyNow order created', [
                    'user_id' => $user->id,
                    'order_id' => $order->order_id,
                    'order_number' => $order->order_number,
                ]);

                return response()->json([
                    'success' => true,
                    'redirect_url' => route('buy.now.checkout.show', ['orderId' => $order->order_id]),
                    'order_id' => $order->order_id,
                    'order_number' => $order->order_number,
                    'message' => 'Đang chuyển đến trang thanh toán...',
                ]);

            } catch (\Throwable $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (InventoryException $exception) {
            Log::warning('DetailController@buyNow insufficient_stock', [
                'product_id' => $productId,
                'variant_id' => $data['variant_id'] ?? null,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        } catch (\Throwable $exception) {
            Log::error('DetailController@buyNow failed', [
                'product_id' => $productId,
                'variant_id' => $data['variant_id'] ?? null,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Không thể xử lý yêu cầu mua ngay lúc này. Vui lòng thử lại.',
            ], 500);
        }
    }

    private function buildProductQuery(int $productId): Builder
    {
        $query = Product::query()
            ->where('product_id', $productId)
            ->where('is_active', true);

        return $this->applyPublishedStatusFilter($query)
            ->with([
                'category',
                'brand',
                'shop',
                'images' => function ($query) {
                    $query->orderByDesc('is_primary')->orderBy('display_order');
                },
                'variants' => function ($query) {
                    $query->with(['attributeValues.attribute'])->orderBy('variant_id');
                },
            ]);
    }

    private function findPublishedProduct(int $productId): Product
    {
        $query = Product::query()
            ->where('product_id', $productId)
            ->where('is_active', true);

        $this->applyPublishedStatusFilter($query);

        $product = $query->first();

        if (! $product) {
            abort(404);
        }

        return $product;
    }

    private function applyPublishedStatusFilter(Builder $query): Builder
    {
        return $query->where('status', ProductStatus::PUBLISHED);
    }

    private function transformProduct(Product $product, string $locale): array
    {
        $variants = $product->variants->map(function (ProductVariant $variant) {
            $attributeValues = $variant->attributeValues->map(function ($attributeValue) {
                return [
                    'attribute_id' => (int) $attributeValue->attribute_id,
                    'attribute_value_id' => (int) $attributeValue->attribute_value_id,
                    'attribute_name' => $attributeValue->attribute?->name ?? '',
                    'value' => $attributeValue->value,
                ];
            })->values()->all();

            $available = $variant->available_quantity ?? max(0, (int) $variant->stock_quantity - (int) ($variant->reserved_quantity ?? 0));

            return [
                'variant_id' => (int) $variant->variant_id,
                'sku' => $variant->sku,
                'price' => (float) $variant->price,
                'discount_price' => $variant->discount_price !== null ? (float) $variant->discount_price : null,
                'final_price' => $variant->discount_price !== null ? (float) $variant->discount_price : (float) $variant->price,
                'stock_quantity' => (int) $variant->stock_quantity,
                'available_quantity' => $available,
                'reserved_quantity' => (int) ($variant->reserved_quantity ?? 0),
                'attribute_values' => $attributeValues,
            ];
        })->values();

        $attributes = [];
        foreach ($variants as $variant) {
            foreach ($variant['attribute_values'] as $attributeValue) {
                $attributeId = $attributeValue['attribute_id'];

                if (! isset($attributes[$attributeId])) {
                    $attributes[$attributeId] = [
                        'attribute_id' => $attributeId,
                        'name' => $attributeValue['attribute_name'],
                        'values' => [],
                    ];
                }

                if (! isset($attributes[$attributeId]['values'][$attributeValue['attribute_value_id']])) {
                    $attributes[$attributeId]['values'][$attributeValue['attribute_value_id']] = [
                        'attribute_value_id' => $attributeValue['attribute_value_id'],
                        'value' => $attributeValue['value'],
                    ];
                }
            }
        }

        $attributes = array_map(function (array $attribute) {
            $attribute['values'] = array_values($attribute['values']);

            return $attribute;
        }, $attributes);

        $imageCollection = $product->images->map(function ($image) {
            return [
                'id' => (int) $image->image_id,
                'url' => $image->image_url,
                'alt' => $image->alt_text,
            ];
        })->values();

        if ($imageCollection->isEmpty()) {
            $imageCollection->push([
                'id' => 0,
                'url' => '/image/ShopnestLogo.png',
                'alt' => 'Product image placeholder',
            ]);
        }

        $finalPrices = $variants->pluck('final_price')->filter(fn ($price) => $price !== null);
        $minPrice = $finalPrices->min() ?? 0;
        $maxPrice = $finalPrices->max() ?? 0;

        $defaultVariant = $variants->first();
        $variantArray = $variants->all();
        $attributesArray = array_values($attributes);

        return [
            'id' => (int) $product->product_id,
            'name' => $product->getTranslation('name', $locale) ?? $product->name,
            'description' => $product->getTranslation('description', $locale) ?? '',
            'category' => $product->category ? [
                'id' => (int) $product->category->category_id,
                'name' => $product->category->getTranslation('name', $locale) ?? $product->category->name,
                'slug' => (string) $product->category->slug,
            ] : null,
            'brand' => $product->brand ? [
                'id' => (int) $product->brand->brand_id,
                'name' => $product->brand->getTranslation('name', $locale) ?? $product->brand->name,
            ] : null,
            'images' => $imageCollection->all(),
            'variants' => $variantArray,
            'attributes' => $attributesArray,
            'default_variant_id' => $defaultVariant['variant_id'] ?? null,
            'min_price' => (float) $minPrice,
            'max_price' => (float) $maxPrice,
            'specifications' => array_map(function (array $attribute) {
                return [
                    'label' => $attribute['name'],
                    'value' => implode(', ', array_map(fn ($value) => $value['value'], $attribute['values'])),
                ];
            }, $attributesArray),
            'shop' => $product->shop ? [
                'id' => (int) $product->shop->id,
                'owner_id' => (int) $product->shop->owner_id,
                'name' => $product->shop->name,
                'logo' => $product->shop->logo,
                'rating' => (float) ($product->shop->rating ?? 0),
                'total_products' => (int) ($product->shop->products()->count() ?? 0),
                'last_active_at' => $product->shop->last_active_at?->diffForHumans(),
            ] : null,
        ];
    }

    private function calculateRatingSummary(int $productId): array
    {
        $ratingQuery = Review::query()
            ->where('product_id', $productId)
            ->where('is_approved', true);

        $average = round((float) ($ratingQuery->avg('rating') ?? 0), 1);
        $counts = Review::query()
            ->where('product_id', $productId)
            ->where('is_approved', true)
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $totalReviews = (int) $counts->sum();

        $breakdown = [];
        for ($rating = 5; $rating >= 1; $rating--) {
            $breakdown[] = [
                'rating' => $rating,
                'count' => (int) ($counts[$rating] ?? 0),
            ];
        }

        return [
            'average' => $average,
            'count' => $totalReviews,
            'breakdown' => $breakdown,
        ];
    }

    private function calculateSoldCount(int $productId): int
    {
        return (int) OrderItem::query()
            ->whereHas('variant', function (Builder $query) use ($productId) {
                $query->where('product_id', $productId);
            })
            ->sum('quantity');
    }

    private function buildReviewsPayload(Request $request, int $productId): array
    {
        $reviewsQuery = Review::query()
            ->where('product_id', $productId)
            ->where('is_approved', true)
            ->with(['user:id,username,email,avatar'])
            ->latest();

        $paginator = $reviewsQuery->paginate(10)->appends($request->query());

        $items = $paginator->through(function (Review $review) {
            return [
                'id' => (int) $review->review_id,
                'rating' => (int) $review->rating,
                'comment' => $review->comment,
                'created_at' => optional($review->created_at)?->toDateTimeString(),
                'created_at_human' => optional($review->created_at)?->diffForHumans(),
                'user' => $review->user ? [
                    'id' => (int) $review->user->id,
                    'username' => $review->user->username ?? $review->user->email,
                    'avatar' => $review->user->avatar,
                ] : null,
            ];
        });

        return [
            'data' => $items->items(),
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
            'links' => [
                'next' => $items->nextPageUrl(),
                'prev' => $items->previousPageUrl(),
            ],
        ];
    }

    private function resolveRelatedProducts(int $productId, ?int $categoryId, ?int $brandId, string $locale): array
    {
        $query = Product::query()
            ->where('product_id', '!=', $productId)
            ->where('is_active', true);

        if ($categoryId) {
            $query->where('category_id', $categoryId);
        } elseif ($brandId) {
            $query->where('brand_id', $brandId);
        }

        $this->applyPublishedStatusFilter($query);

        $products = $query
            ->with([
                'images' => function ($query) {
                    $query->orderByDesc('is_primary')->orderBy('display_order');
                },
                'variants' => function ($query) {
                    $query->orderBy('variant_id');
                },
            ])
            ->limit(8)
            ->get();

        if ($products->isEmpty()) {
            return [];
        }

        $productIds = $products->pluck('product_id')->all();
        $averageRatings = $this->fetchAverageRatings($productIds);
        $soldCounts = $this->fetchSoldCounts($productIds);

        return $products->map(function (Product $product) use ($locale, $averageRatings, $soldCounts) {
            $prices = $product->variants->map(function (ProductVariant $variant) {
                return $variant->discount_price !== null ? (float) $variant->discount_price : (float) $variant->price;
            });

            $image = $product->images->first();

            return [
                'id' => (int) $product->product_id,
                'name' => $product->getTranslation('name', $locale) ?? $product->name,
                'image' => $image?->image_url ?? '/image/ShopnestLogo.png',
                'price' => (float) ($prices->min() ?? 0),
                'max_price' => (float) ($prices->max() ?? 0),
                'rating' => (float) ($averageRatings[$product->product_id] ?? 0),
                'sold_count' => (int) ($soldCounts[$product->product_id] ?? 0),
            ];
        })->values()->all();
    }

    private function fetchAverageRatings(array $productIds): array
    {
        if (empty($productIds)) {
            return [];
        }

        return Review::query()
            ->whereIn('product_id', $productIds)
            ->where('is_approved', true)
            ->selectRaw('product_id, AVG(rating) as avg_rating')
            ->groupBy('product_id')
            ->pluck('avg_rating', 'product_id')
            ->map(fn ($average) => round((float) $average, 1))
            ->toArray();
    }

    private function fetchSoldCounts(array $productIds): array
    {
        if (empty($productIds)) {
            return [];
        }

        return OrderItem::query()
            ->join('product_variants', 'order_items.variant_id', '=', 'product_variants.variant_id')
            ->whereIn('product_variants.product_id', $productIds)
            ->selectRaw('product_variants.product_id as product_id, SUM(order_items.quantity) as total_sold')
            ->groupBy('product_variants.product_id')
            ->pluck('total_sold', 'product_id')
            ->map(fn ($count) => (int) $count)
            ->toArray();
    }

    public function showBuyNowCheckout(int $orderId)
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $locale = app()->getLocale();

        // Find the order and ensure it belongs to the user
        $order = Order::where('order_id', $orderId)
            ->where('customer_id', $user->id)
            ->where('status', OrderStatus::PENDING_CONFIRMATION)
            ->with(['items.variant.product'])
            ->firstOrFail();

        // Calculate totals and resolve the promotion for this pending order
        $subtotal = Localization::resolveNumber($order->sub_total, $locale);
        $shippingFee = Localization::resolveNumber($order->shipping_fee, $locale);

        $options = $this->checkoutPromotion->options($order->items, $user, $subtotal, $shippingFee);
        $appliedPromotion = $this->resolveOrderPromotion($order, $user, $subtotal, $shippingFee, $options);

        $discountAmount = $appliedPromotion['discount'] ?? 0.0;
        $totalAmount = max(0, $subtotal + $shippingFee - $discountAmount);
        $wallet = $this->walletService->forUser($user->id);

        return Inertia::render('Customer/Checkout', [
            'order' => $order,
            'orderItems' => $order->items->map(function ($item) use ($locale) {
                $product = $item->variant?->product;
                $image = $product?->images->first();
                $imageUrl = $image?->image_url ?? null;

                return [
                    'id' => (int) $item->order_item_id,
                    'variant_id' => (int) $item->variant_id,
                    'product_name' => $product
                        ? Localization::resolveField($product->name, $locale, 'Unknown Product')
                        : 'Unknown Product',
                    'variant_name' => Localization::resolveField($item->variant?->name ?? '', $locale, ''),
                    'quantity' => (int) $item->quantity,
                    'unit_price' => Localization::resolveNumber($item->unit_price, $locale),
                    'total_price' => Localization::resolveNumber($item->total_price, $locale),
                    'image' => $imageUrl ?: ($image?->image_path ? '/storage/'.ltrim($image->image_path, '/') : null),
                ];
            }),
            'totals' => [
                'subtotal' => $subtotal,
                'shipping_fee' => $shippingFee,
                'discount_amount' => $discountAmount,
                'total' => $totalAmount,
            ],
            'addresses' => $this->buildAddressPayload($user),
            'paymentMethods' => PaymentService::list(),
            'wallet' => [
                'balance' => (float) $wallet->balance,
                'status' => $wallet->status,
            ],
            'promotion' => $appliedPromotion,
            'promotionOptions' => $options['eligible'],
            'promotionIneligible' => $options['ineligible'],
        ]);
    }

    /**
     * Keep the pending buy-now order in sync with the best public promotion.
     *
     * @param  array{eligible: list<array<string, mixed>>, ineligible: list<array<string, mixed>>}  $options
     * @return array<string, mixed>|null
     */
    private function resolveOrderPromotion(Order $order, User $user, float $subtotal, float $shipping, array $options): ?array
    {
        $applied = $this->checkoutPromotion->orderPromotion($order);

        if ($applied) {
            $promotion = Promotion::find($applied['id']);
            $evaluation = $promotion
                ? $this->checkoutPromotion->evaluate($promotion, $order->items, $user, $subtotal, $shipping)
                : ['eligible' => false, 'discount' => 0.0];

            if (($evaluation['eligible'] ?? false) && ($evaluation['discount'] ?? 0) > 0) {
                if (abs((float) $applied['discount'] - (float) $evaluation['discount']) > 0.009) {
                    $this->checkoutPromotion->applyToOrder($order, $promotion, null, (float) $evaluation['discount']);

                    return $this->checkoutPromotion->orderPromotion($order->fresh());
                }

                return $applied;
            }

            $this->checkoutPromotion->clearOrderPromotion($order);
        }

        if ($this->checkoutPromotion->isOrderOptedOut((int) $order->order_id)) {
            return null;
        }

        $bestId = $this->checkoutPromotion->bestEligible($options);

        if ($bestId === null) {
            return null;
        }

        $promotion = $this->checkoutPromotion->findPublicById($bestId);

        if (! $promotion) {
            return null;
        }

        $discount = (float) ($options['eligible'][0]['discount'] ?? 0);

        if ($discount <= 0) {
            return null;
        }

        $this->checkoutPromotion->applyToOrder($order, $promotion, null, $discount);

        return $this->checkoutPromotion->orderPromotion($order->fresh());
    }

    public function processBuyNowCheckout(Request $request, int $orderId)
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        // Validate request
        $data = $request->validate([
            'provider' => ['required', 'string', 'in:stripe,cod,wallet'],
            'address_id' => ['required', 'integer', 'exists:user_addresses,id'],
        ]);

        // Find the order and ensure it belongs to the user
        $order = Order::where('order_id', $orderId)
            ->where('customer_id', $user->id)
            ->where('status', OrderStatus::PENDING_CONFIRMATION)
            ->firstOrFail();

        // Drop or refresh a promotion that stopped applying before charging.
        $this->checkoutPromotion->revalidateOrder($order, $user);
        $order->refresh();

        $address = UserAddress::where('id', $data['address_id'])
            ->where('user_id', $user->id)
            ->firstOrFail();

        // Keep the order's payment method in sync with the selected provider (1 = COD, 3 = online, 4 = wallet).
        $order->update([
            'payment_method' => match ($data['provider']) {
                'cod' => 1,
                'wallet' => 4,
                default => 3,
            },
            'shipping_address_id' => $address->id,
        ]);

        if ((float) $order->total_amount <= 0) {
            try {
                $this->freeOrderPaymentService->pay($order);
                $this->promotionUsageService->recordForOrder($order);
            } catch (\Throwable $exception) {
                Log::error('DetailController@processBuyNowCheckout free_order_failed', [
                    'order_id' => $orderId,
                    'user_id' => $user->id,
                    'error' => $exception->getMessage(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Không thể xác nhận đơn hàng. Vui lòng thử lại.',
                ], 500);
            }

            return response()->json([
                'success' => true,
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
            } catch (\Throwable $exception) {
                Log::error('DetailController@processBuyNowCheckout wallet_failed', [
                    'order_id' => $orderId,
                    'user_id' => $user->id,
                    'error' => $exception->getMessage(),
                ]);

                $order->update([
                    'status' => OrderStatus::CANCELLED,
                    'payment_status' => PaymentStatus::FAILED,
                ]);
                $this->inventoryService->handleOrderRelease($order);

                return response()->json([
                    'success' => false,
                    'message' => 'Không thể xử lý thanh toán. Vui lòng thử lại.',
                ], 500);
            }

            // Payment already succeeded; a promotion bookkeeping failure must
            // never cancel a paid order.
            try {
                $this->promotionUsageService->recordForOrder($order);
            } catch (\Throwable $exception) {
                Log::warning('DetailController@processBuyNowCheckout promotion_usage_failed', [
                    'order_id' => $orderId,
                    'error' => $exception->getMessage(),
                ]);
            }

            return response()->json([
                'success' => true,
                'redirect_url' => route('user.orders.show', $order->order_id),
                'message' => __('Payment completed with your wallet.'),
            ]);
        }

        try {
            if ($data['provider'] === 'cod') {
                $this->inventoryService->commitReservedForOrder($order);
            }

            $this->promotionUsageService->recordForOrder($order);

            $gateway = PaymentService::make($data['provider']);
            $paymentUrl = $gateway->createPayment($order);

            Log::info('DetailController@processBuyNowCheckout payment initiated', [
                'user_id' => $user->id,
                'order_id' => $order->order_id,
                'provider' => $data['provider'],
                'payment_url' => $paymentUrl,
            ]);

            return response()->json([
                'success' => true,
                'payment_url' => $paymentUrl,
                'message' => 'Đang chuyển đến cổng thanh toán...',
            ]);

        } catch (InvalidArgumentException $exception) {
            Log::warning('DetailController@processBuyNowCheckout invalid_provider', [
                'order_id' => $orderId,
                'user_id' => $user->id,
                'provider' => $data['provider'],
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Phương thức thanh toán không hợp lệ.',
            ], 422);

        } catch (\Throwable $exception) {
            Log::error('DetailController@processBuyNowCheckout failed', [
                'order_id' => $orderId,
                'user_id' => $user->id,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
            ]);

            $order->update([
                'status' => OrderStatus::CANCELLED,
                'payment_status' => PaymentStatus::FAILED,
            ]);
            $this->inventoryService->handleOrderRelease($order);

            return response()->json([
                'success' => false,
                'message' => 'Không thể xử lý thanh toán. Vui lòng thử lại.',
            ], 500);
        }
    }

    private function calculateShippingFee(float $subtotal): float
    {
        if ($subtotal >= 1_000_000) {
            return 0.0;
        }

        return 30_000.0;
    }

    private function buildAddressPayload(User $user): array
    {
        $locale = app()->getLocale();

        return $user->addresses()
            ->with(['province', 'district', 'ward'])
            ->orderBy('is_default', 'desc')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($address) use ($locale) {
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
}
