<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

class PromotionFactory extends Factory
{
    public function definition(): array
    {
        $type = fake()->numberBetween(1, 2); // 1: Percentage, 2: Fixed Amount
        $value = ($type === 1) ? fake()->numberBetween(5, 50) : fake()->numberBetween(10000, 200000);

        return [
            'name' => 'Khuyến mãi '.fake()->words(3, true),
            'description' => fake()->sentence(),
            'type' => $type,
            'value' => $value,
            // Unlimited by default: a random cap/minimum silently truncated the
            // discount and made promotion assertions fail intermittently. Tests
            // that exercise caps or minimums set these explicitly.
            'min_order_amount' => null,
            'max_discount_amount' => null,
            'start_date' => Carbon::now()->subDays(rand(1, 10)),
            'end_date' => Carbon::now()->addDays(rand(15, 60)),
            'usage_limit' => fake()->randomElement([null, 100, 200, 500]),
            'is_active' => true,
        ];
    }
}
