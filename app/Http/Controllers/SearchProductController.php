<?php

namespace App\Http\Controllers;

use App\Services\ProductCatalogService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SearchProductController extends Controller
{
    /**
     * Handle product search with filters and sorting.
     */
    public function index(Request $request, ProductCatalogService $catalog): Response
    {
        $locale = app()->getLocale();

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'category_ids' => array_filter((array) $request->query('category_ids', [])),
            'brand_ids' => array_filter((array) $request->query('brand_ids', [])),
            'price_min' => $request->query('price_min'),
            'price_max' => $request->query('price_max'),
            'rating_min' => $request->query('rating_min'),
            'states' => array_filter((array) $request->query('states', [])),
            'sort' => (string) $request->query('sort', 'popular'),
            'per_page' => (int) $request->query('per_page', 20),
        ];

        $products = $catalog->paginate($filters);

        return Inertia::render('Home/Search', [
            'query' => $filters['search'],
            'total' => $products->total(),
            'products' => $catalog->payload($products, $locale),
            'filters' => $catalog->filterOptions($locale),
            'activeFilters' => [
                'search' => $filters['search'] !== '' ? $filters['search'] : null,
                'category_ids' => $filters['category_ids'] ?: null,
                'brand_ids' => $filters['brand_ids'] ?: null,
                'price_min' => $filters['price_min'] !== null ? (float) $filters['price_min'] : null,
                'price_max' => $filters['price_max'] !== null ? (float) $filters['price_max'] : null,
                'rating_min' => $filters['rating_min'] !== null ? (int) $filters['rating_min'] : null,
                'states' => $filters['states'] ?: null,
                'sort' => $filters['sort'],
            ],
        ]);
    }
}
