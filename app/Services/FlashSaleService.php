<?php

namespace App\Services;

use App\Enums\ProductStatus;
use App\Models\FlashSaleEvent;
use App\Models\FlashSaleProduct;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

class FlashSaleService
{
    /**
     * Return the active flash sale with its purchasable product cards.
     *
     * @return array{event: array<string, mixed>, products: array<int, array<string, mixed>>}|null
     */
    public function activePayload(string $locale): ?array
    {
        try {
            $activeEvent = FlashSaleEvent::query()
                ->where('status', 'active')
                ->where('start_time', '<=', now())
                ->where('end_time', '>=', now())
                ->first();

            if (! $activeEvent) {
                return null;
            }

            $flashSaleProducts = FlashSaleProduct::query()
                ->where('flash_sale_event_id', $activeEvent->id)
                ->where(function (Builder $query) {
                    $query->whereColumn('sold_count', '<', 'quantity_limit')
                        ->orWhere('quantity_limit', 0)
                        ->orWhereNull('quantity_limit');
                })
                ->whereHas('productVariant.product', function (Builder $productQuery) {
                    $productQuery->where('is_active', true);
                    $this->applyPublishedStatusFilter($productQuery);
                })
                ->with([
                    'productVariant.product.category',
                    'productVariant.product.brand',
                    'productVariant.product.images' => function ($query) {
                        $query->orderByDesc('is_primary')->orderBy('display_order');
                    },
                ])
                ->limit(10)
                ->get()
                ->map(function (FlashSaleProduct $flashSaleProduct) use ($locale) {
                    $variant = $flashSaleProduct->productVariant;
                    $product = $variant?->product;

                    if (! $product) {
                        return null;
                    }

                    return [
                        'id' => $product->product_id,
                        'name' => $product->getTranslation('name', $locale),
                        'image' => $this->resolveVariantImage($variant),
                        'price' => (float) $flashSaleProduct->flash_sale_price,
                        'oldPrice' => (float) ($variant?->price ?? 0),
                        'discount' => max(0, round((float) $flashSaleProduct->calculated_discount_percentage, 2)),
                        'category' => $product->category ? $product->category->getTranslation('name', $locale) : null,
                        'brand' => $product->brand?->name ?? null,
                    ];
                })
                ->filter()
                ->values()
                ->toArray();

            if (empty($flashSaleProducts)) {
                return null;
            }

            return [
                'event' => [
                    'id' => $activeEvent->id,
                    'name' => $activeEvent->name,
                    'status' => $activeEvent->status,
                    'start_time' => $activeEvent->start_time?->toIso8601String(),
                    'end_time' => $activeEvent->end_time?->toIso8601String(),
                    'banner_image' => $activeEvent->banner_image,
                ],
                'products' => $flashSaleProducts,
            ];
        } catch (\Throwable $exception) {
            Log::error('Error loading flash sale: '.$exception->getMessage(), ['exception' => $exception]);

            return null;
        }
    }

    private function applyPublishedStatusFilter(Builder $query): Builder
    {
        return $query->where(function (Builder $statusQuery) {
            $statusQuery->where('status', ProductStatus::PUBLISHED->value)
                ->orWhere('status', ProductStatus::PUBLISHED->name)
                ->orWhere('status', 3)
                ->orWhere('status', '3');
        });
    }

    private function resolveVariantImage(?ProductVariant $variant): string
    {
        if (! $variant) {
            return '/images/placeholder.jpg';
        }

        $product = $variant->relationLoaded('product')
            ? $variant->product
            : $variant->product()->with(['images' => function ($query) {
                $query->orderByDesc('is_primary')->orderBy('display_order');
            }])->first();

        if (! $product) {
            return '/images/placeholder.jpg';
        }

        $images = $product->relationLoaded('images')
            ? $product->images
            : $product->images()->orderByDesc('is_primary')->orderBy('display_order')->get();

        if ($variant->image_id) {
            $variantImage = $images->firstWhere('image_id', $variant->image_id);

            if ($variantImage) {
                return $variantImage->image_url;
            }
        }

        $primaryImage = $images->firstWhere('is_primary', true);

        if ($primaryImage) {
            return $primaryImage->image_url;
        }

        $fallbackImage = $images->sortBy('display_order')->first();

        if ($fallbackImage) {
            return $fallbackImage->image_url;
        }

        return '/images/placeholder.jpg';
    }
}
