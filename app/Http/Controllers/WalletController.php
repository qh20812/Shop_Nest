<?php

namespace App\Http\Controllers;

use App\Models\SellerEarning;
use App\Models\User;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Models\WalletWithdrawal;
use App\Services\VietQrService;
use App\Services\WalletService;
use App\Services\WalletTopupService;
use App\Services\WalletWithdrawalService;
use App\Support\BankDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WalletController extends Controller
{
    public function __construct(
        private WalletService $walletService,
        private WalletTopupService $topupService,
        private WalletWithdrawalService $withdrawalService,
        private VietQrService $vietQrService,
    ) {}

    public function state(Request $request): JsonResponse
    {
        return response()->json($this->statePayload($request));
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $workspaceRole = $this->workspaceRole($user);

        return Inertia::render('Wallet/Index', [
            ...$this->statePayload($request),
            'layout' => $workspaceRole ? 'workspace' : 'account',
            'workspace_home' => $workspaceRole ? "/{$workspaceRole}/dashboard" : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function statePayload(Request $request): array
    {
        $user = $request->user();
        $wallet = $this->walletService->forUser($user->id);
        $isSeller = $this->workspaceRole($user) === 'seller';

        // A pending request past its 24h window stops blocking a new one, even
        // before the scheduled expire command runs.
        WalletTopup::query()
            ->where('user_id', $user->id)
            ->where('status', WalletTopup::STATUS_PENDING)
            ->where('expires_at', '<=', now())
            ->update(['status' => WalletTopup::STATUS_EXPIRED]);

        $activeTopup = WalletTopup::query()
            ->where('user_id', $user->id)
            ->where(function ($query) {
                $query->where('status', WalletTopup::STATUS_TRANSFERRED)
                    ->orWhere(function ($query) {
                        $query->where('status', WalletTopup::STATUS_PENDING)
                            ->where('expires_at', '>', now());
                    });
            })
            ->latest('topup_id')
            ->first();

        $recentTopups = WalletTopup::query()
            ->where('user_id', $user->id)
            ->when($activeTopup, fn ($query) => $query->where('topup_id', '!=', $activeTopup->topup_id))
            ->latest('topup_id')
            ->limit(5)
            ->get()
            ->map(fn (WalletTopup $topup) => $this->topupService->present($topup))
            ->values();

        $filters = $request->validate([
            'type' => ['nullable', Rule::in($this->transactionTypes())],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $transactions = $this->walletService
            ->getTransactionHistory($wallet->wallet_id, [
                'type' => $filters['type'] ?? null,
                'date_from' => $filters['from'] ?? null,
                'date_to' => $filters['to'] ?? null,
                'per_page' => 10,
            ])
            ->through(fn (WalletTransaction $transaction) => [
                'transaction_id' => $transaction->transaction_id,
                'type' => $transaction->type,
                'direction' => $transaction->direction,
                'amount' => (float) $transaction->amount,
                'description' => $transaction->description,
                'balance_after' => (float) $transaction->balance_after,
                'created_at' => $transaction->created_at,
            ]);

        return [
            'wallet' => [
                'wallet_id' => $wallet->wallet_id,
                'balance' => (float) $wallet->balance,
                'total_earned' => (float) $wallet->total_earned,
                'total_spent' => (float) $wallet->total_spent,
                'currency' => $wallet->currency,
                'status' => $wallet->status,
            ],
            'is_seller' => $isSeller,
            'activeTopup' => $activeTopup ? $this->topupService->present($activeTopup) : null,
            'recentTopups' => $recentTopups,
            'withdrawals' => $isSeller ? $this->recentWithdrawals($user) : [],
            'activeWithdrawal' => $isSeller ? $this->activeWithdrawal($user) : null,
            'earnings' => $isSeller ? $this->recentEarnings($user) : [],
            'earningsTotals' => $isSeller ? $this->earningTotals($user) : null,
            'withdrawalLimits' => [
                'min' => (float) config('wallet.withdrawal.min_amount', 50000),
                'max' => (float) config('wallet.withdrawal.max_amount', 100000000),
            ],
            'defaultBank' => [
                'bank_bin' => $user->bank_bin ?: BankDirectory::binByName($user->bank_name),
                'bank_name' => $user->bank_name,
                'account_number' => $user->bank_account_number,
                'account_name' => $user->bank_account_name,
            ],
            'bankOptions' => BankDirectory::options(),
            'transactions' => $transactions,
            'filters' => [
                'type' => $filters['type'] ?? '',
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
            ],
            'typeOptions' => $this->typeOptions(),
            'bank' => $this->vietQrService->bankInfo(),
            'limits' => [
                'min' => (float) config('wallet.topup.min_amount', 10000),
                'max' => (float) config('wallet.topup.max_amount', 50000000),
                'ttl_hours' => (int) config('wallet.topup.ttl_hours', 24),
            ],
            'presets' => [100000, 200000, 500000, 1000000],
            'server_time' => now()->toIso8601String(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentWithdrawals(User $user): array
    {
        return WalletWithdrawal::query()
            ->where('user_id', $user->id)
            ->latest('withdrawal_id')
            ->limit(5)
            ->get()
            ->map(fn (WalletWithdrawal $withdrawal) => $this->withdrawalService->present($withdrawal))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function activeWithdrawal(User $user): ?array
    {
        $withdrawal = WalletWithdrawal::query()
            ->where('user_id', $user->id)
            ->whereIn('status', WalletWithdrawal::ACTIVE_STATUSES)
            ->latest('withdrawal_id')
            ->first();

        return $withdrawal ? $this->withdrawalService->present($withdrawal) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentEarnings(User $user): array
    {
        return SellerEarning::query()
            ->where('seller_id', $user->id)
            ->with('order:order_id,order_number')
            ->latest('earning_id')
            ->limit(5)
            ->get()
            ->map(fn (SellerEarning $earning) => [
                'earning_id' => $earning->earning_id,
                'order_id' => $earning->order_id,
                'order_number' => $earning->order?->order_number,
                'gross_amount' => (float) $earning->gross_amount,
                'commission_amount' => (float) $earning->commission_amount,
                'net_amount' => (float) $earning->net_amount,
                'reversed_amount' => (float) $earning->reversed_amount,
                'status' => $earning->status,
                'created_at' => $earning->created_at,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{net: float, commission: float, reversed: float, count: int}
     */
    private function earningTotals(User $user): array
    {
        $query = SellerEarning::query()->where('seller_id', $user->id);

        return [
            'net' => (float) (clone $query)->sum('net_amount'),
            'commission' => (float) (clone $query)->sum('commission_amount'),
            'reversed' => (float) (clone $query)->sum('reversed_amount'),
            'count' => (int) (clone $query)->count(),
        ];
    }

    private function workspaceRole(User $user): ?string
    {
        return $user->role()->where('name->en', 'Seller')->exists() ? 'seller' : null;
    }

    /**
     * @return list<string>
     */
    private function transactionTypes(): array
    {
        return array_keys($this->typeOptions());
    }

    /**
     * @return array<string, string>
     */
    private function typeOptions(): array
    {
        return [
            WalletTransaction::TYPE_TOP_UP => 'Top up',
            WalletTransaction::TYPE_PURCHASE => 'Order payment',
            WalletTransaction::TYPE_REFUND => 'Refund',
            WalletTransaction::TYPE_PROMOTION_BUDGET => 'Promotion budget',
            WalletTransaction::TYPE_PROMOTION_REFUND => 'Promotion budget refund',
            WalletTransaction::TYPE_ADJUSTMENT => 'Adjustment',
            WalletTransaction::TYPE_MIGRATION => 'Wallet migration',
            WalletTransaction::TYPE_EARNING => 'Order earning',
            WalletTransaction::TYPE_EARNING_REVERSAL => 'Earning reversal',
            WalletTransaction::TYPE_WITHDRAWAL => 'Withdrawal',
            WalletTransaction::TYPE_WITHDRAWAL_REFUND => 'Withdrawal returned',
        ];
    }
}
