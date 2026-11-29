<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductCatalogService
{
    /**
     * Build and paginate the storefront product query.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $keyword = trim((string) ($filters['search'] ?? ''));
        $categoryIds = $this->intList($filters['category_ids'] ?? []);
        $productIds = $this->intList($filters['product_ids'] ?? []);
        $brandIds = $this->intList($filters['brand_ids'] ?? []);
        $priceMin = $this->numberOrNull($filters['price_min'] ?? null);
        $priceMax = $this->numberOrNull($filters['price_max'] ?? null);
        $ratingMin = $this->numberOrNull($filters['rating_min'] ?? null);
        $states = array_values(array_filter((array) ($filters['states'] ?? []), 'is_string'));
        $sort = (string) ($filters['sort'] ?? 'popular');
        $perPage = max(1, min(60, (int) ($filters['per_page'] ?? 20)));

        $query = Product::query()
            ->with(['images' => function ($query) {
                $query->orderByDesc('is_primary')->orderBy('display_order');
            }, 'variants'])
            ->where('is_active', true);

        if ($keyword !== '') {
            $query->where(function ($query) use ($keyword) {
                $term = mb_strtolower($keyword);

                foreach (['name', 'description'] as $column) {
                    foreach (['vi', 'en'] as $locale) {
                        $query->orWhereRaw(
                            "LOWER(JSON_EXTRACT({$column}, ?)) LIKE ?",
                            ['$."'.$locale.'"', '%'.$term.'%']
                        );
                    }
                }
            });
        }

        if ($categoryIds !== []) {
            $query->whereIn('category_id', $categoryIds);
        }

        if ($productIds !== []) {
            $query->whereIn('product_id', $productIds);
        }

        if ($brandIds !== []) {
            $query->whereIn('brand_id', $brandIds);
        }

        if ($priceMin !== null || $priceMax !== null) {
            $query->whereHas('variants', function ($query) use ($priceMin, $priceMax) {
                if ($priceMin !== null) {
                    $query->where(function ($query) use ($priceMin) {
                        $query->where('discount_price', '>=', $priceMin)
                            ->orWhere(function ($query) use ($priceMin) {
                                $query->whereNull('discount_price')->where('price', '>=', $priceMin);
                            });
                    });
                }

                if ($priceMax !== null) {
                    $query->where(function ($query) use ($priceMax) {
                        $query->where('discount_price', '<=', $priceMax)
                            ->orWhere(function ($query) use ($priceMax) {
                                $query->whereNull('discount_price')->where('price', '<=', $priceMax);
                            });
                    });
                }
            });
        }

        $avgRatingSub = DB::table('order_reviews')
            ->join('orders', 'order_reviews.order_id', '=', 'orders.order_id')
            ->join('order_items', 'orders.order_id', '=', 'order_items.order_id')
            ->join('product_variants', 'order_items.variant_id', '=', 'product_variants.variant_id')
            ->whereColumn('product_variants.product_id', 'products.product_id')
            ->selectRaw('AVG(order_reviews.rating)');

        $ratingCountSub = DB::table('order_reviews')
            ->join('orders', 'order_reviews.order_id', '=', 'orders.order_id')
            ->join('order_items', 'orders.order_id', '=', 'order_items.order_id')
            ->join('product_variants', 'order_items.variant_id', '=', 'product_variants.variant_id')
            ->whereColumn('product_variants.product_id', 'products.product_id')
            ->selectRaw('COUNT(order_reviews.id)');

        $query->addSelect([
            'avg_rating' => $avgRatingSub,
            'rating_count' => $ratingCountSub,
        ]);

        if ($ratingMin !== null) {
            $query->whereRaw('(
                SELECT AVG(order_reviews.rating)
                FROM order_reviews
                JOIN orders ON order_reviews.order_id = orders.order_id
                JOIN order_items ON orders.order_id = order_items.order_id
                JOIN product_variants ON order_items.variant_id = product_variants.variant_id
                WHERE product_variants.product_id = products.product_id
            ) >= ?', [$ratingMin]);
        }

        if ($states !== []) {
            $query->where(function ($query) use ($states) {
                foreach ($states as $state) {
                    if ($state === 'new') {
                        $query->orWhere('created_at', '>=', now()->subDays(14));
                    }

                    if ($state === 'sale') {
                        $query->orWhereHas('variants', function ($query) {
                            $query->whereNotNull('discount_price');
                        });
                    }
                }
            });
        }

        $this->applySort($query, $sort);

        return $query->paginate($perPage)->appends(request()->query());
    }

    /**
     * Transform a paginator into the storefront card collection.
     *
     * @return array<int, array<string, mixed>>
     */
    public function cards(LengthAwarePaginator $paginator, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $favoritedProductIds = $this->favoritedProductIds();

        return $paginator->getCollection()
            ->map(fn (Product $product) => $this->toCard($product, $locale, $favoritedProductIds))
            ->values()
            ->all();
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, current_page: int, last_page: int, per_page: int, total: int}
     */
    public function payload(LengthAwarePaginator $paginator, ?string $locale = null): array
    {
        return [
            'data' => $this->cards($paginator, $locale),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }

    /**
     * @return array{categories: array<int, array{id: int, name: string, slug: string}>, brands: array<int, array{id: int, name: string}>, ratingOptions: array<int, int>, states: array<int, string>, sortOptions: array<int, array{value: string, label: string}>}
     */
    public function filterOptions(string $locale): array
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->limit(50)
            ->get()
            ->map(fn (Category $category) => [
                'id' => $category->category_id,
                'name' => $category->localizedName($locale),
                'slug' => (string) $category->slug,
            ])
            ->values()
            ->all();

        $brands = Brand::query()
            ->where('is_active', true)
            ->limit(50)
            ->get()
            ->map(fn (Brand $brand) => [
                'id' => $brand->brand_id,
                'name' => $brand->getTranslation('name', $locale) ?? $brand->name,
            ])
            ->values()
            ->all();

        return [
            'categories' => $categories,
            'brands' => $brands,
            'ratingOptions' => [5, 4, 3],
            'states' => ['new', 'sale'],
            'sortOptions' => $this->sortOptions(),
        ];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function sortOptions(): array
    {
        return [
            ['value' => 'popular', 'label' => __('Most popular')],
            ['value' => 'price_asc', 'label' => __('Price: Low to High')],
            ['value' => 'price_desc', 'label' => __('Price: High to Low')],
            ['value' => 'newest', 'label' => __('Newest')],
        ];
    }

    private function applySort(Builder $query, string $sort): void
    {
        switch ($sort) {
            case 'price_asc':
                $query->addSelect([
                    'min_effective_price' => ProductVariant::selectRaw('MIN(LEAST(COALESCE(discount_price, price), price))')
                        ->whereColumn('product_id', 'products.product_id'),
                ])->orderBy('min_effective_price');
                break;
            case 'price_desc':
                $query->addSelect([
                    'min_effective_price' => ProductVariant::selectRaw('MIN(LEAST(COALESCE(discount_price, price), price))')
                        ->whereColumn('product_id', 'products.product_id'),
                ])->orderByDesc('min_effective_price');
                break;
            case 'newest':
                $query->orderByDesc('created_at');
                break;
            case 'popular':
            default:
                $query->orderByDesc('created_at');
        }
    }

    /**
     * @param  array<int, int>  $favoritedProductIds
     * @return array<string, mixed>
     */
    private function toCard(Product $product, string $locale, array $favoritedProductIds): array
    {
        $primaryImage = $product->images->first();
        $imageUrl = $primaryImage?->image_url;

        if ($imageUrl && ! preg_match('#^(https?://|/)#', $imageUrl)) {
            $imageUrl = Storage::url($imageUrl);
        }

        $minPrice = null;
        $maxPrice = null;
        $minDiscount = null;

        foreach ($product->variants as $variant) {
            $price = (float) $variant->price;
            $discount = $variant->discount_price !== null ? (float) $variant->discount_price : null;
            $minPrice = $minPrice === null ? $price : min($minPrice, $price);
            $maxPrice = $maxPrice === null ? $price : max($maxPrice, $price);

            if ($discount !== null) {
                $minDiscount = $minDiscount === null ? $discount : min($minDiscount, $discount);
            }
        }

        $isSale = $minDiscount !== null && $minDiscount < $minPrice;
        $currentPrice = $isSale ? $minDiscount : $minPrice;
        $originalPrice = $isSale ? $minPrice : null;

        return [
            'id' => $product->product_id,
            'image' => $imageUrl ?? null,
            'name' => $product->getTranslation('name', $locale) ?? '',
            'rating' => $product->avg_rating !== null ? round((float) $product->avg_rating, 1) : null,
            'ratingCount' => $product->rating_count !== null ? (int) $product->rating_count : 0,
            'currentPrice' => $currentPrice,
            'originalPrice' => $originalPrice,
            'isSale' => $isSale,
            'isNew' => $product->created_at && $product->created_at->gt(now()->subDays(14)),
            'favorited' => in_array($product->product_id, $favoritedProductIds, true),
        ];
    }

    /**
     * @return array<int, int>
     */
    private function favoritedProductIds(): array
    {
        $user = Auth::user();

        if (! $user || ! method_exists($user, 'defaultWishlist')) {
            return [];
        }

        $wishlist = $user->defaultWishlist();

        return $wishlist
            ? $wishlist->wishlistItems()->pluck('product_id')->map(fn ($id) => (int) $id)->all()
            : [];
    }

    /**
     * @return array<int, int>
     */
    private function intList(mixed $value): array
    {
        return collect((array) $value)
            ->map(fn ($item) => (int) $item)
            ->filter(fn (int $item) => $item > 0)
            ->values()
            ->all();
    }

    private function numberOrNull(mixed $value): float|int|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
