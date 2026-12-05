<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\WalletWithdrawal;
use App\Notifications\WalletWithdrawalNotification;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Seller cash-out flow.
 *
 * Money is held in the wallet when the request is created (debit), refunded on
 * cancel/reject, and an admin sends the actual bank transfer manually before
 * marking the request paid.
 */
class WalletWithdrawalService
{
    public function __construct(private WalletService $walletService) {}

    /**
     * @param  array{bank_name?: string|null, bank_bin?: string|null, account_number?: string|null, account_name?: string|null}  $bank
     */
    public function create(User $user, float $amount, array $bank = []): WalletWithdrawal
    {
        $this->assertSeller($user);
        $this->assertAmountWithinLimits($amount);

        return Cache::lock('wallet-withdrawal:create:'.$user->id, 10)->block(5, function () use ($user, $amount, $bank) {
            try {
                return DB::transaction(function () use ($user, $amount, $bank) {
                    $wallet = $this->walletService->forUser($user->id);

                    if (! $wallet->isActive()) {
                        throw new InvalidArgumentException('Your wallet is locked. Contact support before withdrawing.');
                    }

                    $hasActive = WalletWithdrawal::query()
                        ->where('user_id', $user->id)
                        ->whereIn('status', WalletWithdrawal::ACTIVE_STATUSES)
                        ->lockForUpdate()
                        ->exists();

                    if ($hasActive) {
                        throw new InvalidArgumentException('You already have a withdrawal request waiting for review.');
                    }

                    if ((float) $wallet->balance < $amount) {
                        throw new InvalidArgumentException('The requested amount exceeds your available balance.');
                    }

                    $withdrawal = WalletWithdrawal::create([
                        'user_id' => $user->id,
                        'wallet_id' => $wallet->wallet_id,
                        'code' => $this->generateCode(),
                        'amount' => $amount,
                        'bank_name' => $bank['bank_name'] ?? null,
                        'bank_bin' => $bank['bank_bin'] ?? null,
                        'account_number' => $bank['account_number'] ?? null,
                        'account_name' => $bank['account_name'] ?? null,
                        'status' => WalletWithdrawal::STATUS_PENDING,
                        'requested_at' => now(),
                    ]);

                    // Hold the funds immediately so the same balance cannot be
                    // requested twice while the admin reviews.
                    $this->walletService->debit(
                        $wallet->wallet_id,
                        $amount,
                        WalletTransaction::TYPE_WITHDRAWAL,
                        'Withdrawal request '.$withdrawal->code,
                        'wallet_withdrawal',
                        $withdrawal->withdrawal_id,
                        false,
                        false,
                    );

                    return $withdrawal->fresh(['user', 'wallet']);
                });
            } catch (Exception $exception) {
                if (str_contains($exception->getMessage(), 'Insufficient wallet balance')) {
                    throw new InvalidArgumentException('The requested amount exceeds your available balance.');
                }

                throw $exception;
            }
        });
    }

    public function cancel(User $user, WalletWithdrawal $withdrawal): WalletWithdrawal
    {
        $this->assertOwner($user, $withdrawal);

        $withdrawal = DB::transaction(function () use ($withdrawal) {
            $locked = WalletWithdrawal::query()->lockForUpdate()->findOrFail($withdrawal->withdrawal_id);

            if (! $locked->isPending()) {
                throw new InvalidArgumentException('Only a pending withdrawal can be cancelled.');
            }

            $this->refundHeldAmount($locked, 'Withdrawal cancelled '.$locked->code);

            $locked->update([
                'status' => WalletWithdrawal::STATUS_CANCELLED,
                'reviewed_at' => now(),
            ]);

            return $locked->fresh(['user', 'wallet']);
        });

        return $withdrawal;
    }

    public function markPaid(User $admin, WalletWithdrawal $withdrawal): WalletWithdrawal
    {
        $withdrawal = DB::transaction(function () use ($admin, $withdrawal) {
            $locked = WalletWithdrawal::query()->lockForUpdate()->findOrFail($withdrawal->withdrawal_id);

            if (! $locked->isPending()) {
                throw new InvalidArgumentException('This withdrawal request has already been processed.');
            }

            $locked->update([
                'status' => WalletWithdrawal::STATUS_PAID,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'paid_at' => now(),
            ]);

            return $locked->fresh(['user', 'wallet']);
        });

        $this->notifyUser($withdrawal, 'paid');

        return $withdrawal;
    }

    public function reject(User $admin, WalletWithdrawal $withdrawal, string $reason): WalletWithdrawal
    {
        $withdrawal = DB::transaction(function () use ($admin, $withdrawal, $reason) {
            $locked = WalletWithdrawal::query()->lockForUpdate()->findOrFail($withdrawal->withdrawal_id);

            if (! $locked->isPending()) {
                throw new InvalidArgumentException('This withdrawal request has already been processed.');
            }

            $this->refundHeldAmount($locked, 'Withdrawal rejected '.$locked->code);

            $locked->update([
                'status' => WalletWithdrawal::STATUS_REJECTED,
                'reject_reason' => $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            return $locked->fresh(['user', 'wallet']);
        });

        $this->notifyUser($withdrawal, 'rejected');

        return $withdrawal;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(WalletWithdrawal $withdrawal): array
    {
        return [
            'withdrawal_id' => $withdrawal->withdrawal_id,
            'code' => $withdrawal->code,
            'status' => $withdrawal->status,
            'amount' => (float) $withdrawal->amount,
            'bank_name' => $withdrawal->bank_name,
            'bank_bin' => $withdrawal->bank_bin,
            'account_number' => $withdrawal->account_number,
            'account_name' => $withdrawal->account_name,
            'requested_at' => $withdrawal->requested_at,
            'reviewed_at' => $withdrawal->reviewed_at,
            'paid_at' => $withdrawal->paid_at,
            'reject_reason' => $withdrawal->reject_reason,
            'created_at' => $withdrawal->created_at,
            'metadata' => $withdrawal->metadata,
        ];
    }

    public function notifyAdmins(WalletWithdrawal $withdrawal): void
    {
        $admins = User::query()
            ->whereHas('roles', fn ($query) => $query->where('name->en', 'Admin'))
            ->get();

        foreach ($admins as $admin) {
            NotificationService::sendToUser(
                $admin,
                'Withdrawal request awaiting review',
                'Withdrawal '.$withdrawal->code.' of '.number_format((float) $withdrawal->amount, 0, ',', '.').' VND is waiting for a bank transfer.',
                NotificationType::ADMIN_WALLET_WITHDRAWAL,
                $withdrawal,
                '/admin/wallet-withdrawals',
            );

            if ($admin->email) {
                $admin->notify(new WalletWithdrawalNotification($withdrawal, 'requested'));
            }
        }
    }

    private function refundHeldAmount(WalletWithdrawal $withdrawal, string $description): void
    {
        $this->walletService->credit(
            $withdrawal->wallet_id,
            (float) $withdrawal->amount,
            WalletTransaction::TYPE_WITHDRAWAL_REFUND,
            $description,
            'wallet_withdrawal',
            $withdrawal->withdrawal_id,
            false,
            false,
            false,
        );
    }

    private function assertSeller(User $user): void
    {
        if (! $user->role()->where('name->en', 'Seller')->exists()) {
            throw new InvalidArgumentException('Only sellers can withdraw earnings.');
        }
    }

    private function assertAmountWithinLimits(float $amount): void
    {
        $min = (float) config('wallet.withdrawal.min_amount', 50000);
        $max = (float) config('wallet.withdrawal.max_amount', 100000000);

        if ($amount < $min) {
            throw new InvalidArgumentException('The minimum withdrawal amount is '.number_format($min, 0, ',', '.').' VND.');
        }

        if ($amount > $max) {
            throw new InvalidArgumentException('The maximum withdrawal amount is '.number_format($max, 0, ',', '.').' VND.');
        }
    }

    private function assertOwner(User $user, WalletWithdrawal $withdrawal): void
    {
        if ((int) $withdrawal->user_id !== (int) $user->id) {
            throw new InvalidArgumentException('You are not allowed to modify this withdrawal request.');
        }
    }

    private function generateCode(): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = '';

            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, 25)];
            }

            if (! WalletWithdrawal::where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new InvalidArgumentException('Unable to generate a unique withdrawal code. Please try again.');
    }

    private function notifyUser(WalletWithdrawal $withdrawal, string $event): void
    {
        $user = $withdrawal->user;

        if (! $user) {
            return;
        }

        $amount = number_format((float) $withdrawal->amount, 0, ',', '.').' VND';

        if ($event === 'paid') {
            NotificationService::sendToUser(
                $user,
                'Withdrawal paid',
                'Withdrawal '.$withdrawal->code.' of '.$amount.' has been transferred to your bank account.',
                NotificationType::WALLET_WITHDRAWAL_PAID,
                $withdrawal,
                '/wallet',
            );
        } else {
            NotificationService::sendToUser(
                $user,
                'Withdrawal rejected',
                'Withdrawal '.$withdrawal->code.' of '.$amount.' was rejected and the amount is back in your wallet. '.($withdrawal->reject_reason ?? ''),
                NotificationType::WALLET_WITHDRAWAL_REJECTED,
                $withdrawal,
                '/wallet',
            );
        }

        if ($user->email) {
            $user->notify(new WalletWithdrawalNotification($withdrawal, $event, $withdrawal->reject_reason));
        }
    }
}
