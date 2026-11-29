<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Promotion;
use App\Models\PromotionCode;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Evaluate promotions for the checkout, rank them and keep an order's
 * promotion selection in sync with its totals.
 *
 * Only "public" promotions (no active code) are listed in the picker. Codes
 * stay an explicit opt-in through the manual field, so a private voucher is
 * never exposed to every shopper.
 */
class CheckoutPromotionService
{
    public const REASON_INACTIVE = 'inactive';

    public const REASON_UPCOMING = 'upcoming';

    public const REASON_EXPIRED = 'expired';

    public const REASON_USAGE_LIMIT = 'usage_limit';

    public const REASON_BUDGET = 'budget';

    public const REASON_PER_CUSTOMER = 'per_customer';

    public const REASON_FIRST_TIME = 'first_time';

    public const REASON_MIN_ORDER = 'min_order';

    public const REASON_NO_MATCHING_ITEMS = 'no_matching_items';

    public function __construct(
        private PromotionEligibilityService $eligibility,
        private PromotionUsageService $usage,
    ) {}

    /**
     * Public promotions split into selectable and disabled groups.
     *
     * @return array{eligible: list<array<string, mixed>>, ineligible: list<array<string, mixed>>}
     */
    public function options(iterable $items, ?User $user, float $subtotal, float $shippingFee = 0.0): array
    {
        $promotions = Promotion::query()
            ->where('is_active', true)
            ->where(function (Builder $query) {
                $query->whereNull('start_date')->orWhere('start_date', '<=', now());
            })
            ->where(function (Builder $query) {
                $query->whereNull('end_date')->orWhere('end_date', '>=', now());
            })
            ->whereDoesntHave('codes', function (Builder $query) {
                $query->where('is_active', true);
            })
            ->orderByDesc('promotion_id')
            ->get();

        $eligible = [];
        $ineligible = [];

        foreach ($promotions as $promotion) {
            $evaluation = $this->evaluate($promotion, $items, $user, $subtotal, $shippingFee);
            $payload = $this->payload($promotion, $evaluation);

            if ($evaluation['eligible']) {
                $eligible[] = $payload;
            } else {
                $ineligible[] = $payload;
            }
        }

        usort($eligible, function (array $left, array $right) {
            return $right['discount'] <=> $left['discount'];
        });

        return ['eligible' => $eligible, 'ineligible' => $ineligible];
    }

    /**
     * @return array{eligible: bool, reason: string|null, discount: float}
     */
    public function evaluate(
        Promotion $promotion,
        iterable $items,
        ?User $user,
        float $subtotal,
        float $shippingFee = 0.0,
    ): array {
        $now = now();

        if (! $promotion->is_active) {
            return $this->result(false, self::REASON_INACTIVE);
        }

        if ($promotion->start_date && $now->lt($promotion->start_date)) {
            return $this->result(false, self::REASON_UPCOMING);
        }

        if ($promotion->end_date && $now->gt($promotion->end_date)) {
            return $this->result(false, self::REASON_EXPIRED);
        }

        if ($promotion->usage_limit !== null && (int) $promotion->used_count >= (int) $promotion->usage_limit) {
            return $this->result(false, self::REASON_USAGE_LIMIT);
        }

        if ($promotion->isDailyLimitExceeded()) {
            return $this->result(false, self::REASON_USAGE_LIMIT);
        }

        if ($promotion->isBudgetExceeded()) {
            return $this->result(false, self::REASON_BUDGET);
        }

        if ($user && $promotion->per_customer_limit !== null
            && $this->customerUsageCount($user, $promotion) >= (int) $promotion->per_customer_limit) {
            return $this->result(false, self::REASON_PER_CUSTOMER);
        }

        if ($promotion->first_time_customer_only && $user
            && Order::where('customer_id', $user->id)->exists()) {
            return $this->result(false, self::REASON_FIRST_TIME);
        }

        if ($promotion->min_order_amount && $subtotal < (float) $promotion->min_order_amount) {
            return $this->result(false, self::REASON_MIN_ORDER);
        }

        $discount = $this->calculateDiscount($promotion, $items, $subtotal, $shippingFee);

        if ($discount <= 0) {
            return $this->result(false, self::REASON_NO_MATCHING_ITEMS);
        }

        return $this->result(true, null, $discount);
    }

    public function calculateDiscount(
        Promotion $promotion,
        iterable $items,
        float $subtotal,
        float $shippingFee = 0.0,
    ): float {
        if ($subtotal <= 0) {
            return 0.0;
        }

        if ($promotion->min_order_amount && $subtotal < (float) $promotion->min_order_amount) {
            return 0.0;
        }

        $discountable = $this->eligibility->eligibleSubtotal($promotion, $items);

        if ($discountable <= 0) {
            return 0.0;
        }

        $discount = match ((int) $promotion->type) {
            1 => $discountable * ((float) $promotion->value / 100),
            2 => min((float) $promotion->value, $discountable),
            3 => max(0.0, $shippingFee),
            default => 0.0,
        };

        if ($promotion->max_discount_amount !== null) {
            $discount = min($discount, (float) $promotion->max_discount_amount);
        }

        return round(max(0.0, min($discount, $discountable + $shippingFee)), 2);
    }

    public function subtotal(iterable $items): float
    {
        return $this->eligibility->subtotal($items);
    }

    /**
     * A promotion the picker may apply without asking for a code.
     */
    public function findPublicById(int $promotionId): ?Promotion
    {
        return Promotion::query()
            ->whereKey($promotionId)
            ->where('is_active', true)
            ->whereDoesntHave('codes', function (Builder $query) {
                $query->where('is_active', true);
            })
            ->first();
    }

    public function bestEligible(array $options): ?int
    {
        $first = $options['eligible'][0] ?? null;

        return $first !== null ? (int) $first['id'] : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function orderPromotion(Order $order): ?array
    {
        $order->loadMissing('promotions');

        $promotion = $order->promotions->first();

        if (! $promotion) {
            return null;
        }

        $promotionCodeId = $promotion->pivot->promotion_code_id ?? null;
        $promotionCode = $promotionCodeId !== null ? PromotionCode::find($promotionCodeId) : null;

        return $this->appliedPayload(
            $promotion,
            $promotionCode,
            (float) $promotion->pivot->discount_applied,
        );
    }

    /**
     * Keep the pivot and the order totals in sync. Usage counters are recorded
     * later, when payment starts, so abandoning the page costs nothing.
     */
    public function applyToOrder(Order $order, Promotion $promotion, ?PromotionCode $promotionCode, float $discount): void
    {
        DB::transaction(function () use ($order, $promotion, $promotionCode, $discount) {
            $this->usage->releaseForOrder($order);

            $order->promotions()->detach();
            $order->promotions()->attach($promotion->promotion_id, [
                'promotion_code_id' => $promotionCode?->promotion_code_id,
                'discount_applied' => round($discount, 2),
            ]);

            $this->syncOrderTotals($order, round($discount, 2));
        });
    }

    public function clearOrderPromotion(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $this->usage->releaseForOrder($order);

            $order->promotions()->detach();

            $this->syncOrderTotals($order, 0.0);
        });
    }

    /**
     * Drop or refresh the order's promotion before the payment is created.
     */
    public function revalidateOrder(Order $order, User $user): void
    {
        $order->loadMissing(['items.variant.product', 'promotions']);

        $promotion = $order->promotions->first();

        if (! $promotion) {
            return;
        }

        $evaluation = $this->evaluate(
            $promotion,
            $order->items,
            $user,
            (float) $order->sub_total,
            (float) $order->shipping_fee,
        );

        if (! $evaluation['eligible'] || $evaluation['discount'] <= 0) {
            $this->clearOrderPromotion($order);

            return;
        }

        $promotionCodeId = $promotion->pivot->promotion_code_id ?? null;
        $promotionCode = $promotionCodeId !== null ? PromotionCode::find($promotionCodeId) : null;

        $this->applyToOrder($order, $promotion, $promotionCode, $evaluation['discount']);
    }

    public function orderOptOutKey(int $orderId): string
    {
        return "checkout.promotion_opt_out.{$orderId}";
    }

    public function isOrderOptedOut(int $orderId): bool
    {
        return (bool) session($this->orderOptOutKey($orderId), false);
    }

    public function markOrderOptedOut(int $orderId, bool $optedOut = true): void
    {
        if ($optedOut) {
            session([$this->orderOptOutKey($orderId) => true]);

            return;
        }

        session()->forget($this->orderOptOutKey($orderId));
    }

    /**
     * @return array<string, mixed>
     */
    public function appliedPayload(Promotion $promotion, ?PromotionCode $promotionCode, float $discount, bool $autoApplied = false): array
    {
        return [
            'id' => (int) $promotion->promotion_id,
            'promotion_id' => (int) $promotion->promotion_id,
            'name' => $promotion->name,
            'code' => $promotionCode?->code ?? '',
            'discount' => round($discount, 2),
            'type' => (int) $promotion->type,
            'value' => (float) $promotion->value,
            'max_discount_amount' => $promotion->max_discount_amount !== null
                ? (float) $promotion->max_discount_amount
                : null,
            'auto_applied' => $autoApplied,
        ];
    }

    private function syncOrderTotals(Order $order, float $discount): void
    {
        $subtotal = (float) $order->sub_total;
        $shipping = (float) $order->shipping_fee;
        $total = max(0.0, $subtotal + $shipping - $discount);

        $order->update([
            'discount_amount' => $discount,
            'total_amount' => $total,
            'total_amount_base' => $total,
        ]);
    }

    /**
     * @param  array{eligible: bool, reason: string|null, discount: float}  $evaluation
     * @return array<string, mixed>
     */
    private function payload(Promotion $promotion, array $evaluation): array
    {
        return [
            'id' => (int) $promotion->promotion_id,
            'name' => $promotion->name,
            'description' => $promotion->description,
            'type' => (int) $promotion->type,
            'value' => (float) $promotion->value,
            'min_order_amount' => $promotion->min_order_amount !== null
                ? (float) $promotion->min_order_amount
                : null,
            'max_discount_amount' => $promotion->max_discount_amount !== null
                ? (float) $promotion->max_discount_amount
                : null,
            'end_date' => $promotion->end_date?->toIso8601String(),
            'discount' => $evaluation['discount'],
            'eligible' => $evaluation['eligible'],
            'reason' => $evaluation['reason'],
        ];
    }

    /**
     * @return array{eligible: bool, reason: string|null, discount: float}
     */
    private function result(bool $eligible, ?string $reason, float $discount = 0.0): array
    {
        return [
            'eligible' => $eligible,
            'reason' => $reason,
            'discount' => round($discount, 2),
        ];
    }

    private function customerUsageCount(User $user, Promotion $promotion): int
    {
        return Order::query()
            ->where('customer_id', $user->id)
            ->whereHas('promotions', function (Builder $query) use ($promotion) {
                $query->where('promotions.promotion_id', $promotion->promotion_id)
                    ->whereNull('order_promotion.released_at');
            })
            ->count();
    }
}
