<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A seller request to move wallet balance out to their bank account.
 *
 * The wallet is debited when the request is created (the money is held), and
 * credited back if the request is rejected or cancelled. An admin then sends
 * the bank transfer manually and marks the request as paid.
 */
class WalletWithdrawal extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * Statuses that still block creating another withdrawal request.
     *
     * @var list<string>
     */
    public const ACTIVE_STATUSES = [self::STATUS_PENDING];

    protected $primaryKey = 'withdrawal_id';

    protected $fillable = [
        'user_id',
        'wallet_id',
        'code',
        'amount',
        'bank_name',
        'bank_bin',
        'account_number',
        'account_name',
        'status',
        'requested_at',
        'reviewed_by',
        'reviewed_at',
        'paid_at',
        'reject_reason',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'requested_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'paid_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'wallet_id', 'wallet_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }
}
