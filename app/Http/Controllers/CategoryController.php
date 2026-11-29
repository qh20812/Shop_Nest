<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\ProductCatalogService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(): Response
    {
        $locale = app()->getLocale();

        $categories = Category::query()
            ->where('is_active', true)
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->get();

        $activeIds = $categories->pluck('category_id')->map(fn ($id) => (int) $id)->all();
        $childrenByParent = $categories->groupBy(fn (Category $category) => $category->parent_category_id ?? 0);

        $roots = $categories
            ->filter(fn (Category $category) => ! $category->parent_category_id || ! in_array((int) $category->parent_category_id, $activeIds, true))
            ->sortBy(fn (Category $category) => $category->localizedName($locale))
            ->values();

        if ($roots->isEmpty() && $categories->isNotEmpty()) {
            $roots = $categories->sortBy(fn (Category $category) => $category->localizedName($locale))->values();
        }

        $roots = $roots
            ->map(fn (Category $category) => $this->directoryNode($category, $childrenByParent, $locale))
            ->all();

        return Inertia::render('Home/Categories/Index', [
            'categories' => $roots,
        ]);
    }

    public function show(Request $request, Category $category, ProductCatalogService $catalog): Response
    {
        abort_unless($category->is_active, 404);

        $locale = app()->getLocale();

        $activeCategories = Category::query()
            ->where('is_active', true)
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->get();
        $childrenByParent = $activeCategories->groupBy('parent_category_id');

        $filters = [
            'category_ids' => $this->descendantIds($category, $childrenByParent),
            'brand_ids' => array_filter((array) $request->query('brand_ids', [])),
            'price_min' => $request->query('price_min'),
            'price_max' => $request->query('price_max'),
            'rating_min' => $request->query('rating_min'),
            'states' => array_filter((array) $request->query('states', [])),
            'sort' => (string) $request->query('sort', 'popular'),
            'per_page' => (int) $request->query('per_page', 20),
        ];

        $products = $catalog->paginate($filters);

        $children = $childrenByParent
            ->get($category->category_id, collect())
            ->sortBy(fn (Category $child) => $child->localizedName($locale))
            ->values()
            ->map(fn (Category $child) => [
                'id' => $child->category_id,
                'name' => $child->localizedName($locale),
                'slug' => (string) $child->slug,
                'product_count' => $this->totalProductCount($child, $childrenByParent),
            ])
            ->all();

        return Inertia::render('Home/Categories/Show', [
            'category' => [
                'id' => $category->category_id,
                'name' => $category->localizedName($locale),
                'slug' => (string) $category->slug,
                'description' => $category->localizedDescription($locale),
                'image_url' => $this->imageUrl($category->image_url),
            ],
            'ancestors' => $this->ancestors($category, $locale),
            'children' => $children,
            'products' => $catalog->payload($products, $locale),
            'filters' => $catalog->filterOptions($locale),
            'activeFilters' => [
                'brand_ids' => $filters['brand_ids'] ?: null,
                'price_min' => $filters['price_min'] !== null ? (float) $filters['price_min'] : null,
                'price_max' => $filters['price_max'] !== null ? (float) $filters['price_max'] : null,
                'rating_min' => $filters['rating_min'] !== null ? (int) $filters['rating_min'] : null,
                'states' => $filters['states'] ?: null,
                'sort' => $filters['sort'],
            ],
        ]);
    }

    /**
     * @param  Collection<int, Category>  $childrenByParent
     * @return array<string, mixed>
     */
    private function directoryNode(Category $category, Collection $childrenByParent, string $locale): array
    {
        $children = $childrenByParent
            ->get($category->category_id, collect())
            ->sortBy(fn (Category $child) => $child->localizedName($locale))
            ->values()
            ->map(fn (Category $child) => [
                'id' => $child->category_id,
                'name' => $child->localizedName($locale),
                'slug' => (string) $child->slug,
                'url' => $this->categoryUrl($child),
                'product_count' => $this->totalProductCount($child, $childrenByParent),
            ])
            ->all();

        return [
            'id' => $category->category_id,
            'name' => $category->localizedName($locale),
            'slug' => (string) $category->slug,
            'url' => $this->categoryUrl($category),
            'description' => $category->localizedDescription($locale),
            'image_url' => $this->imageUrl($category->image_url),
            'product_count' => $this->totalProductCount($category, $childrenByParent),
            'children' => $children,
        ];
    }

    private function categoryUrl(Category $category): string
    {
        if (filled($category->slug)) {
            return '/danh-muc/'.$category->slug;
        }

        return '/search?category_ids[]='.$category->category_id;
    }

    /**
     * @return array<int, array{id: int, name: string, slug: string}>
     */
    private function ancestors(Category $category, string $locale): array
    {
        $ancestors = [];
        $visited = [$category->category_id];
        $parent = $category->parent;

        while ($parent && ! in_array($parent->category_id, $visited, true)) {
            $visited[] = $parent->category_id;

            if ($parent->is_active) {
                array_unshift($ancestors, [
                    'id' => $parent->category_id,
                    'name' => $parent->localizedName($locale),
                    'slug' => (string) $parent->slug,
                ]);
            }

            $parent = $parent->parent;
        }

        return $ancestors;
    }

    /**
     * @param  Collection<int, Category>  $childrenByParent
     * @return array<int, int>
     */
    private function descendantIds(Category $category, Collection $childrenByParent): array
    {
        $ids = [$category->category_id];
        $stack = [$category->category_id];

        while ($stack !== []) {
            $parentId = array_pop($stack);

            foreach ($childrenByParent->get($parentId, collect()) as $child) {
                if (in_array($child->category_id, $ids, true)) {
                    continue;
                }

                $ids[] = $child->category_id;
                $stack[] = $child->category_id;
            }
        }

        return $ids;
    }

    /**
     * @param  Collection<int, Category>  $childrenByParent
     */
    private function totalProductCount(Category $category, Collection $childrenByParent, array $visited = []): int
    {
        if (in_array($category->category_id, $visited, true)) {
            return 0;
        }

        $visited[] = $category->category_id;
        $total = (int) ($category->products_count ?? 0);

        foreach ($childrenByParent->get($category->category_id, collect()) as $child) {
            $total += $this->totalProductCount($child, $childrenByParent, $visited);
        }

        return $total;
    }

    private function imageUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        if (preg_match('#^(https?://|/)#', $url)) {
            return $url;
        }

        return Storage::url($url);
    }
}
