<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $primaryKey = 'order_item_id';

    protected $fillable = [
        'order_id',
        'seller_id',
        'commission_rate',
        'discount_share',
        'variant_id',
        'quantity',
        'unit_price',
        'total_price',
        'original_currency',
        'original_unit_price',
        'original_total_price',
    ];

    protected $casts = [
        'commission_rate' => 'decimal:2',
        'discount_share' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'total_price' => 'decimal:2',
    ];

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function variant(): BelongsTo
    {
        // Soft-deleted variants must remain readable from historical orders.
        return $this->belongsTo(ProductVariant::class, 'variant_id')->withTrashed();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'order_id');
    }
}
