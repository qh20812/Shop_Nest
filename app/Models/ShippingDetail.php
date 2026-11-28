<?php

namespace App\Models;

use App\Enums\ShippingStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShippingDetail extends Model
{
    use HasFactory;

    protected $primaryKey = 'shipping_detail_id';

    protected $fillable = [
        'order_id',
        'shipping_provider',
        'provider_name',
        'tracking_number',
        'external_order_id',
        'status',
        'shipping_fee',
        'status_history',
    ];

    protected $casts = [
        'status' => ShippingStatus::class,
        'shipping_fee' => 'decimal:2',
        'status_history' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'order_id');
    }
}
