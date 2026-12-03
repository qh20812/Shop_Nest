<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $price = fake()->numberBetween(10000, 1000000);

        return [
            'product_id' => Product::factory(),
            'variant_name' => fake()->words(2, true),
            'option_values' => [],
            'option_signature' => fake()->unique()->bothify('SIG-####??'),
            'sku' => fake()->unique()->bothify('SKU-#####??'),
            'price' => $price,
            // 5-30% off, never a token 1.000đ discount on a 38M item.
            'discount_price' => max(1000, (int) round($price * rand(70, 95) / 100)),
            // Never 0 and never 1: checkout tests put up to 5 units in the cart
            // and a stock of 1 made the order flow fail randomly. Tests that
            // need low or zero stock set it explicitly (`['stock_quantity' => 0]`).
            'stock_quantity' => fake()->numberBetween(10, 100),
            'reserved_quantity' => 0,
        ];
    }
}
