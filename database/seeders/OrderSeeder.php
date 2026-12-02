<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\ShipperProfile;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\SellerEarningService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

class OrderSeeder extends Seeder
{
    /**
     * How many days back the orders are spread over. 30% of the orders land in
     * the last 25 days so "this month" always has revenue, the rest are spread
     * over the previous months so the charts are not a single spike.
     */
    private const WINDOW_DAYS = 180;

    public function run(): void
    {
        $customers = Role::where('name->en', 'Customer')->first()?->users;
        $variants = ProductVariant::query()
            ->with(['product.shop'])
            ->where('stock_quantity', '>', 0)
            ->whereHas('product', fn ($query) => $query->where('status', 'published')->where('is_active', true))
            ->get();

        if (! $customers || $customers->isEmpty() || $variants->isEmpty()) {
            $this->command?->info('Không đủ customer/variant để seed đơn hàng.');

            return;
        }

        if (Order::query()->exists()) {
            $this->command?->info('Orders already seeded, skipping.');

            return;
        }

        $shipperIds = ShipperProfile::where('status', 'approved')->pluck('user_id');

        if ($shipperIds->isEmpty()) {
            $shipperIds = User::whereHas('roles', fn ($query) => $query->where('name->en', 'Shipper'))->pluck('id');
        }

        // Phân bố trạng thái hợp lý để mọi màn hình (customer/seller/admin/shipper) đều có dữ liệu.
        $statuses = array_merge(
            array_fill(0, 10, OrderStatus::PENDING_CONFIRMATION->value),
            array_fill(0, 12, OrderStatus::PROCESSING->value),
            array_fill(0, 6, OrderStatus::PENDING_ASSIGNMENT->value),
            array_fill(0, 12, OrderStatus::ASSIGNED_TO_SHIPPER->value),
            array_fill(0, 14, OrderStatus::DELIVERING->value),
            array_fill(0, 20, OrderStatus::DELIVERED->value),
            array_fill(0, 14, OrderStatus::COMPLETED->value),
            array_fill(0, 6, OrderStatus::CANCELLED->value),
            array_fill(0, 6, OrderStatus::RETURNED->value),
        );

        $priceBands = $this->buildPriceBands($variants);
        $earningService = app(SellerEarningService::class);

        foreach ($customers as $customer) {
            // Mỗi khách hàng có một địa chỉ mặc định.
            $address = $customer->addresses()->first()
                ?? UserAddress::factory()->create([
                    'user_id' => $customer->id,
                    'full_name' => $customer->full_name,
                    'phone_number' => $customer->phone_number ?: fake()->numerify('09########'),
                    'is_default' => true,
                ]);

            $orderCount = rand(1, 5);

            for ($i = 0; $i < $orderCount; $i++) {
                $status = $statuses[array_rand($statuses)];
                $placedAt = $this->randomPlacedAt();

                $items = [];
                $subTotal = 0.0;

                foreach ($this->pickBasket($priceBands) as [$variant, $quantity]) {
                    $unitPrice = (float) ($variant->discount_price ?? $variant->price);
                    $lineTotal = $unitPrice * $quantity;
                    $subTotal += $lineTotal;

                    $items[] = [
                        'variant_id' => $variant->variant_id,
                        'quantity' => $quantity,
                        'unit_price' => $unitPrice,
                        'total_price' => $lineTotal,
                        'original_currency' => 'VND',
                        'original_unit_price' => (float) $variant->price,
                        'original_total_price' => (float) $variant->price * $quantity,
                        'seller_id' => $variant->product?->seller_id,
                        'commission_rate' => (float) ($variant->product?->shop?->commission_rate ?? 10),
                        'discount_share' => 0,
                    ];
                }

                $shippingFee = (float) collect([0, 0, 20000, 30000, 40000])->random();
                $totalAmount = $subTotal + $shippingFee;

                $needsShipper = in_array($status, [
                    OrderStatus::ASSIGNED_TO_SHIPPER->value,
                    OrderStatus::DELIVERING->value,
                    OrderStatus::DELIVERED->value,
                    OrderStatus::COMPLETED->value,
                    OrderStatus::RETURNED->value,
                ], true);

                $hasShipped = in_array($status, [
                    OrderStatus::DELIVERING->value,
                    OrderStatus::DELIVERED->value,
                    OrderStatus::COMPLETED->value,
                    OrderStatus::RETURNED->value,
                ], true);

                $hasDelivered = in_array($status, [
                    OrderStatus::DELIVERED->value,
                    OrderStatus::COMPLETED->value,
                    OrderStatus::RETURNED->value,
                ], true);

                $paymentStatus = match ($status) {
                    OrderStatus::CANCELLED->value => collect(['unpaid', 'refunded'])->random(),
                    OrderStatus::RETURNED->value => 'refunded',
                    OrderStatus::DELIVERED->value, OrderStatus::COMPLETED->value => 'paid',
                    OrderStatus::PENDING_CONFIRMATION->value => collect(['unpaid', 'paid'])->random(),
                    default => 'paid',
                };

                [$shippedAt, $deliveredAt] = $this->shipmentTimeline($placedAt, $hasShipped, $hasDelivered);

                $order = Order::factory()->create([
                    'customer_id' => $customer->id,
                    'shipping_address_id' => $address->id,
                    'sub_total' => $subTotal,
                    'shipping_fee' => $shippingFee,
                    'discount_amount' => 0,
                    'total_amount' => $totalAmount,
                    'currency' => 'VND',
                    'exchange_rate' => 1,
                    'total_amount_base' => $totalAmount,
                    'status' => $status,
                    'payment_status' => $paymentStatus,
                    'payment_method' => rand(1, 3),
                    'shipper_id' => $needsShipper && $shipperIds->isNotEmpty() ? $shipperIds->random() : null,
                    'shipped_at' => $shippedAt,
                    'delivered_at' => $deliveredAt,
                    'created_at' => $placedAt,
                    'updated_at' => $deliveredAt ?? $shippedAt ?? $placedAt,
                ]);

                $order->items()->createMany($items);

                // Credit the seller wallets for orders that already completed,
                // so the seller earnings + wallet pages have real data.
                if (in_array($status, [OrderStatus::DELIVERED->value, OrderStatus::COMPLETED->value], true)
                    && $paymentStatus === 'paid') {
                    try {
                        $earningService->recordForOrder($order->fresh('items'));
                    } catch (Throwable $exception) {
                        $this->command?->warn('Seller earning skipped for order '.$order->order_id.': '.$exception->getMessage());
                    }
                }
            }
        }
    }

    /**
     * Absolute price bands (VND) keep the basket realistic regardless of how the
     * catalog is priced: cheap accessories, mid-range goods, larger electronics
     * and a small pool of premium items.
     *
     * @return array{cheap: Collection, mid: Collection, high: Collection, premium: Collection}
     */
    private function buildPriceBands($variants): array
    {
        $sorted = $variants
            ->sortBy(fn (ProductVariant $variant) => (float) ($variant->discount_price ?? $variant->price))
            ->values();

        $byPrice = fn (?int $min, ?int $max = null) => $sorted
            ->filter(function (ProductVariant $variant) use ($min, $max) {
                $price = (float) ($variant->discount_price ?? $variant->price);

                return ($min === null || $price >= $min) && ($max === null || $price < $max);
            })
            ->values();

        $fallback = function (int $fromPercent, int $toPercent) use ($sorted) {
            $total = $sorted->count();

            return $sorted
                ->slice((int) floor($total * $fromPercent / 100), max(1, (int) floor($total * ($toPercent - $fromPercent) / 100)))
                ->values();
        };

        $cheap = $byPrice(null, 500_000);
        $mid = $byPrice(500_000, 1_500_000);
        $high = $byPrice(1_500_000, 6_000_000);
        $premium = $byPrice(10_000_000);

        return [
            'cheap' => $cheap->isNotEmpty() ? $cheap : $fallback(0, 35),
            'mid' => $mid->isNotEmpty() ? $mid : $fallback(35, 65),
            'high' => $high->isNotEmpty() ? $high : $fallback(65, 95),
            'premium' => $premium->isNotEmpty() ? $premium : $sorted->slice(-3)->values(),
        ];
    }

    /**
     * 55% small baskets, 30% medium, 12% large, 3% premium (one expensive item).
     * Each basket is trimmed so it stays inside its price ceiling.
     *
     * @return array<int, array{0: ProductVariant, 1: int}>
     */
    private function pickBasket(array $bands): array
    {
        $roll = rand(1, 100);

        if ($roll <= 55) {
            $quantity = rand(1, 100) <= 20 ? 2 : 1;

            return $this->trimToCeiling([[$bands['cheap']->random(), $quantity]], 1_000_000);
        }

        if ($roll <= 85) {
            $pool = $bands['cheap']->merge($bands['mid'])->values();
            $picks = $pool->random(min(2, $pool->count()))->unique('variant_id')->take(rand(1, 2));

            return $this->trimToCeiling(
                $picks->map(fn (ProductVariant $variant) => [$variant, 1])->values()->all(),
                1_500_000
            );
        }

        if ($roll <= 97) {
            $pool = $bands['mid']->merge($bands['high'])->values();
            $picks = $pool->random(min(3, $pool->count()))->unique('variant_id')->take(rand(2, 3));

            return $this->trimToCeiling(
                $picks->map(fn (ProductVariant $variant) => [$variant, 1])->values()->all(),
                6_000_000
            );
        }

        return [[$bands['premium']->random(), 1]];
    }

    /**
     * @param  array<int, array{0: ProductVariant, 1: int}>  $items
     * @return array<int, array{0: ProductVariant, 1: int}>
     */
    private function trimToCeiling(array $items, float $ceiling): array
    {
        $kept = [];
        $total = 0.0;

        foreach ($items as [$variant, $quantity]) {
            $unit = (float) ($variant->discount_price ?? $variant->price);
            $line = $unit * $quantity;

            if ($kept !== [] && $total + $line > $ceiling) {
                continue;
            }

            $kept[] = [$variant, $quantity];
            $total += $line;
        }

        return $kept !== [] ? $kept : [array_values($items)[0]];
    }

    private function randomPlacedAt(): Carbon
    {
        // 35% of the orders land between the start of the current month and now
        // so "revenue this month" is never empty; the rest are spread over the
        // previous 180 days.
        if (rand(1, 100) <= 35) {
            $startOfMonth = Carbon::now()->startOfMonth();
            $seconds = max(1, $startOfMonth->diffInSeconds(Carbon::now()));

            return Carbon::now()->subSeconds(rand(0, $seconds));
        }

        return Carbon::now()
            ->subDays(rand(35, self::WINDOW_DAYS))
            ->setTime(rand(7, 22), rand(0, 59));
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function shipmentTimeline(Carbon $placedAt, bool $hasShipped, bool $hasDelivered): array
    {
        if (! $hasShipped) {
            return [null, null];
        }

        $shippedAt = $placedAt->copy()->addDays(rand(1, 3));
        $shippedAt = $shippedAt->isFuture() ? Carbon::now()->subHours(rand(2, 48)) : $shippedAt;

        if (! $hasDelivered) {
            return [$shippedAt, null];
        }

        $deliveredAt = $shippedAt->copy()->addDays(rand(0, 4));
        $deliveredAt = $deliveredAt->isFuture() ? Carbon::now()->subHours(rand(0, 24)) : $deliveredAt;

        if ($deliveredAt->lessThan($shippedAt)) {
            $deliveredAt = $shippedAt->copy();
        }

        return [$shippedAt, $deliveredAt];
    }
}
