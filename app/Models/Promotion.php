<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Promotion extends Model
{
    use HasFactory, SoftDeletes;

    protected $primaryKey = 'promotion_id';

    protected $fillable = [
        'name',
        'description',
        'type',
        'value',
        'min_order_amount',
        'max_discount_amount',
        'start_date',
        'end_date',
        'usage_limit',
        'used_count',
        'is_active',
        'priority',
        'stackable',
        'customer_eligibility',
        'geographic_restrictions',
        'product_restrictions',
        'budget_limit',
        'budget_used',
        'daily_usage_limit',
        'daily_usage_count',
        'per_customer_limit',
        'first_time_customer_only',
        'minimum_cart_value',
        'maximum_discount_amount',
        'time_restrictions',
        'auto_apply_condition',
        'terms_and_conditions',
        'last_used_at',
        'selection_rules',
        'auto_apply_new_products',
        'created_by_type',
        'seller_id',
        'budget_source',
        'allocated_budget',
        'spent_budget',
        'roi_percentage',
    ];

    protected $casts = [
        'start_date' => 'datetime',
        'end_date' => 'datetime',
        'last_used_at' => 'datetime',
        'customer_eligibility' => 'array',
        'geographic_restrictions' => 'array',
        'product_restrictions' => 'array',
        'time_restrictions' => 'array',
        'selection_rules' => 'array',
        'is_active' => 'boolean',
        'stackable' => 'boolean',
        'first_time_customer_only' => 'boolean',
        'auto_apply_new_products' => 'boolean',
        'budget_limit' => 'decimal:2',
        'budget_used' => 'decimal:2',
        'minimum_cart_value' => 'decimal:2',
        'maximum_discount_amount' => 'decimal:2',
        'priority' => 'string',
        'allocated_budget' => 'decimal:2',
        'spent_budget' => 'decimal:2',
        'roi_percentage' => 'decimal:2',
        'created_by_type' => 'string',
        'budget_source' => 'string',
    ];

    /**
     * The orders that belong to the promotion.
     */
    public function orders(): BelongsToMany
    {
        return $this->belongsToMany(
            Order::class,
            'order_promotion',  // Tên bảng trung gian
            'promotion_id',       // Khóa ngoại của Promotion trong bảng trung gian
            'order_id'            // Khóa ngoại của Order trong bảng trung gian
        )->withPivot('discount_applied');
    }

    /**
     * The products that belong to the promotion.
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(
            Product::class,
            'promotion_products',
            'promotion_id',
            'product_id'
        );
    }

    /**
     * The categories that belong to the promotion.
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(
            Category::class,
            'promotion_categories',
            'promotion_id',
            'category_id'
        );
    }

    public function codes(): HasMany
    {
        return $this->hasMany(PromotionCode::class, 'promotion_id', 'promotion_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /**
     * Get the audit logs for this promotion
     */
    public function auditLogs()
    {
        return $this->hasMany(PromotionAuditLog::class, 'promotion_id');
    }

    /**
     * Get the performance metrics for this promotion
     */
    public function performanceMetrics()
    {
        return $this->hasMany(PromotionPerformanceMetric::class, 'promotion_id');
    }

    /**
     * Import batches that generated associations for this promotion
     */
    public function imports()
    {
        return $this->hasMany(PromotionImport::class, 'promotion_id');
    }

    public function sellerParticipations(): HasMany
    {
        return $this->hasMany(SellerPromotionParticipation::class, 'platform_promotion_id', 'promotion_id');
    }

    /**
     * Check if promotion is active and within date range
     */
    public function isActive(): bool
    {
        return $this->is_active
            && (! $this->start_date || $this->start_date <= now())
            && (! $this->end_date || $this->end_date >= now());
    }

    /**
     * Check if promotion budget is exceeded
     */
    public function isBudgetExceeded(): bool
    {
        return $this->budget_limit && $this->budget_used >= $this->budget_limit;
    }

    /**
     * Check if daily usage limit is exceeded
     */
    public function isDailyLimitExceeded(): bool
    {
        return $this->daily_usage_limit && $this->daily_usage_count >= $this->daily_usage_limit;
    }

    /**
     * Check if promotion can be used
     */
    public function canBeUsed(): bool
    {
        return $this->isActive()
            && ! $this->isBudgetExceeded()
            && ! $this->isDailyLimitExceeded()
            && ($this->usage_limit === null || $this->used_count < $this->usage_limit);
    }

    /**
     * Apply the promotion (increment counters on both budget columns).
     */
    public function apply(float $discountAmount): void
    {
        $this->increment('used_count');
        $this->increment('daily_usage_count');
        $this->increment('budget_used', $discountAmount);
        $this->increment('spent_budget', $discountAmount);
        $this->update(['last_used_at' => now()]);
    }

    /**
     * Scope by the computed lifecycle status.
     */
    public function scopeOfStatus(Builder $query, string $status): Builder
    {
        $now = now();

        return match ($status) {
            'draft', 'upcoming' => $query->where('start_date', '>', $now),
            'active' => $query->where('start_date', '<=', $now)
                ->where('end_date', '>=', $now)
                ->where('is_active', true),
            'paused' => $query->where('start_date', '<=', $now)
                ->where('end_date', '>=', $now)
                ->where('is_active', false),
            'expired' => $query->where('end_date', '<', $now),
            default => $query,
        };
    }

    /**
     * Scope to get active promotions
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)
            ->where('start_date', '<=', now())
            ->where('end_date', '>=', now());
    }

    /**
     * Scope to promotions a shopper can see and still redeem.
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where('is_active', true)
            ->where(function (Builder $builder) use ($now) {
                $builder->whereNull('start_date')->orWhere('start_date', '<=', $now);
            })
            ->where(function (Builder $builder) use ($now) {
                $builder->whereNull('end_date')->orWhere('end_date', '>=', $now);
            })
            ->where(function (Builder $builder) {
                $builder->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit');
            })
            ->where(function (Builder $builder) {
                $builder->whereNull('budget_limit')->orWhereColumn('budget_used', '<', 'budget_limit');
            })
            ->whereDoesntHave('codes', function (Builder $builder) {
                $builder->where('is_active', true);
            });
    }

    /**
     * Scope to get high priority promotions
     */
    public function scopeHighPriority($query)
    {
        return $query->whereIn('priority', ['high', 'urgent']);
    }

    /**
     * Scope to get stackable promotions
     */
    public function scopeStackable($query)
    {
        return $query->where('stackable', true);
    }
}
