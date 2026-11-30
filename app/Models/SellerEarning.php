<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One seller's share of one delivered order.
 *
 * The row doubles as the idempotency key for the wallet credit
 * (unique order_id + seller_id) and as the audit trail for reversals.
 */
class SellerEarning extends Model
{
    use HasFactory;

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_REVERSED = 'reversed';

    protected $primaryKey = 'earning_id';

    protected $fillable = [
        'order_id',
        'seller_id',
        'wallet_id',
        'gross_amount',
        'discount_amount',
        'commission_rate',
        'commission_amount',
        'net_amount',
        'reversed_amount',
        'status',
        'wallet_transaction_id',
        'metadata',
    ];

    protected $casts = [
        'gross_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'commission_rate' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'reversed_amount' => 'decimal:2',
        'metadata' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'order_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'wallet_id', 'wallet_id');
    }

    public function walletTransaction(): BelongsTo
    {
        return $this->belongsTo(WalletTransaction::class, 'wallet_transaction_id', 'transaction_id');
    }

    public function isFullyReversed(): bool
    {
        return (float) $this->reversed_amount >= (float) $this->net_amount - 0.001;
    }

    public function outstandingAmount(): float
    {
        return max(0, round((float) $this->net_amount - (float) $this->reversed_amount, 2));
    }
}
