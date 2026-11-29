<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Promotion;
use App\Services\FlashSaleService;
use App\Services\ProductCatalogService;
use App\Services\PromotionService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PromotionController extends Controller
{
    /**
     * Promotion type keys mapped to their stored integer values.
     */
    private const TYPE_MAP = [
        'percentage' => 1,
        'fixed_amount' => 2,
        'free_shipping' => 3,
        'buy_x_get_y' => 4,
    ];

    public function __construct(
        private PromotionService $promotionService,
        private FlashSaleService $flashSaleService,
        private ProductCatalogService $catalog,
    ) {}

    public function index(Request $request): Response
    {
        $locale = app()->getLocale();
        $type = $this->normalizeType($request->query('type'));
        $sort = $request->query('sort') === 'newest' ? 'newest' : 'ending';

        $baseQuery = Promotion::query()->publiclyVisible();

        $typeCounts = [
            'all' => (clone $baseQuery)->count(),
            'percentage' => (clone $baseQuery)->where('type', self::TYPE_MAP['percentage'])->count(),
            'fixed_amount' => (clone $baseQuery)->where('type', self::TYPE_MAP['fixed_amount'])->count(),
            'free_shipping' => (clone $baseQuery)->where('type', self::TYPE_MAP['free_shipping'])->count(),
            'buy_x_get_y' => (clone $baseQuery)->where('type', self::TYPE_MAP['buy_x_get_y'])->count(),
        ];

        $promotions = (clone $baseQuery)
            ->with(['categories' => fn ($query) => $query->where('is_active', true)])
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->when($type !== null, fn ($query) => $query->where('type', self::TYPE_MAP[$type]))
            ->when(
                $sort === 'newest',
                fn ($query) => $query->orderByDesc('created_at'),
                fn ($query) => $query->orderBy('end_date'),
            )
            ->paginate(10)
            ->withQueryString();

        $promotions->through(fn (Promotion $promotion) => $this->indexPayload($promotion, $locale));

        return Inertia::render('Home/Promotions/Index', [
            'flashSale' => $this->flashSaleService->activePayload($locale),
            'promotions' => $promotions,
            'typeCounts' => $typeCounts,
            'filters' => [
                'type' => $type,
                'sort' => $sort,
            ],
        ]);
    }

    public function show(Promotion $promotion): Response
    {
        $locale = app()->getLocale();

        $promotion = Promotion::query()
            ->publiclyVisible()
            ->findOrFail($promotion->promotion_id);

        $productIds = $promotion->products()
            ->where('products.is_active', true)
            ->pluck('products.product_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $products = null;

        if ($productIds !== []) {
            $paginator = $this->catalog->paginate([
                'product_ids' => $productIds,
                'per_page' => 8,
                'sort' => 'newest',
            ]);

            $products = $this->catalog->payload($paginator, $locale);
        }

        $categories = $promotion->categories()
            ->where('is_active', true)
            ->get()
            ->map(fn (Category $category) => [
                'id' => $category->category_id,
                'name' => $category->localizedName($locale),
                'slug' => (string) $category->slug,
                'url' => $category->slug
                    ? '/danh-muc/'.$category->slug
                    : '/search?category_ids[]='.$category->category_id,
            ])
            ->values()
            ->all();

        return Inertia::render('Home/Promotions/Show', [
            'promotion' => [
                'id' => $promotion->promotion_id,
                'name' => $promotion->name,
                'description' => $promotion->description,
                'type' => $this->promotionService->resolveTypeForResponse($promotion->type),
                'value' => (float) $promotion->value,
                'min_order_amount' => $promotion->min_order_amount !== null ? (float) $promotion->min_order_amount : null,
                'max_discount_amount' => $promotion->max_discount_amount !== null ? (float) $promotion->max_discount_amount : null,
                'start_date' => $promotion->start_date?->toIso8601String(),
                'end_date' => $promotion->end_date?->toIso8601String(),
                'first_time_customer_only' => (bool) $promotion->first_time_customer_only,
                'per_customer_limit' => $promotion->per_customer_limit !== null ? (int) $promotion->per_customer_limit : null,
                'terms_and_conditions' => $promotion->terms_and_conditions,
                'products_count' => count($productIds),
                'categories_count' => count($categories),
                'categories' => $categories,
                'cta_url' => $this->ctaUrl($categories),
                'url' => '/promotion/'.$promotion->promotion_id,
            ],
            'categories' => $categories,
            'products' => $products,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function indexPayload(Promotion $promotion, string $locale): array
    {
        $categories = $promotion->categories
            ->map(fn (Category $category) => [
                'id' => $category->category_id,
                'name' => $category->localizedName($locale),
                'slug' => (string) $category->slug,
                'url' => $category->slug
                    ? '/danh-muc/'.$category->slug
                    : '/search?category_ids[]='.$category->category_id,
            ])
            ->values()
            ->all();

        return [
            'id' => $promotion->promotion_id,
            'name' => $promotion->name,
            'description' => $promotion->description,
            'type' => $this->promotionService->resolveTypeForResponse($promotion->type),
            'value' => (float) $promotion->value,
            'min_order_amount' => $promotion->min_order_amount !== null ? (float) $promotion->min_order_amount : null,
            'max_discount_amount' => $promotion->max_discount_amount !== null ? (float) $promotion->max_discount_amount : null,
            'start_date' => $promotion->start_date?->toIso8601String(),
            'end_date' => $promotion->end_date?->toIso8601String(),
            'first_time_customer_only' => (bool) $promotion->first_time_customer_only,
            'per_customer_limit' => $promotion->per_customer_limit !== null ? (int) $promotion->per_customer_limit : null,
            'products_count' => (int) ($promotion->products_count ?? 0),
            'categories_count' => count($categories),
            'categories' => $categories,
            'cta_url' => $this->ctaUrl($categories),
            'url' => '/promotion/'.$promotion->promotion_id,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $categories
     */
    private function ctaUrl(array $categories): string
    {
        $first = $categories[0] ?? null;

        if (is_array($first) && isset($first['url']) && is_string($first['url'])) {
            return $first['url'];
        }

        return '/search';
    }

    private function normalizeType(mixed $type): ?string
    {
        if (! is_string($type) || ! array_key_exists($type, self::TYPE_MAP)) {
            return null;
        }

        return $type;
    }
}
