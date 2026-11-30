<?php

namespace App\Support;

use App\Models\ProductVariant;
use App\Models\Shop;

/**
 * Shared rules for snapshotting who sold an item and how much of an order-level
 * discount belongs to it. Used by every order creation path (cart, buy-now and
 * checkout) so the seller settlement always has the same inputs.
 */
class SellerSnapshot
{
    /**
     * @return array{seller_id: int|null, commission_rate: float|null}
     */
    public static function forVariant(ProductVariant $variant): array
    {
        $product = $variant->product;

        if (! $product || $product->seller_id === null) {
            return ['seller_id' => null, 'commission_rate' => null];
        }

        $sellerId = (int) $product->seller_id;
        $rate = null;

        if ($product->shop_id !== null) {
            $rate = Shop::query()->whereKey($product->shop_id)->value('commission_rate');
        }

        if ($rate === null) {
            $rate = Shop::query()->where('owner_id', $sellerId)->value('commission_rate');
        }

        return [
            'seller_id' => $sellerId,
            'commission_rate' => $rate !== null
                ? (float) $rate
                : (float) config('marketplace.default_commission_rate', 10),
        ];
    }

    /**
     * Split an order-level discount across lines by subtotal share.
     *
     * @param  list<array{key: int|string, subtotal: float}>  $lines
     * @return array<int|string, float> keyed by line key
     */
    public static function allocateDiscount(array $lines, float $discount, float $subtotal): array
    {
        $shares = [];

        foreach ($lines as $line) {
            $shares[$line['key']] = 0.0;
        }

        if ($discount <= 0 || $subtotal <= 0 || $lines === []) {
            return $shares;
        }

        // A discount can never be worth more than the goods it applies to.
        $discount = min($discount, $subtotal);
        $remaining = round($discount, 2);
        $lastIndex = count($lines) - 1;

        foreach ($lines as $index => $line) {
            if ($index === $lastIndex) {
                $share = max(0, $remaining);
            } else {
                $share = min($remaining, round($discount * ($line['subtotal'] / $subtotal), 2));
            }

            $shares[$line['key']] = round($share, 2);
            $remaining = round($remaining - $share, 2);
        }

        return $shares;
    }
}
