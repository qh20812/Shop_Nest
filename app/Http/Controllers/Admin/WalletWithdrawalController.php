<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WalletWithdrawal;
use App\Services\WalletWithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class WalletWithdrawalController extends Controller
{
    public function __construct(private WalletWithdrawalService $withdrawalService) {}

    public function index(Request $request): JsonResponse|Response
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:pending,paid,rejected,cancelled,all'],
            'code' => ['nullable', 'string', 'max:6'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $statusFilter = $filters['status'] ?? WalletWithdrawal::STATUS_PENDING;
        $statusFilter = $statusFilter === 'all' ? null : $statusFilter;

        $query = WalletWithdrawal::query()
            ->with(['user:id,username,email', 'wallet', 'reviewedBy:id,username'])
            ->when($statusFilter, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['code'] ?? null, fn ($query, $code) => $query->where('code', strtoupper($code)));

        // The payout queue is worked oldest first; history is newest first.
        if ($statusFilter === WalletWithdrawal::STATUS_PENDING) {
            $query->orderBy('requested_at')->orderBy('withdrawal_id');
        } else {
            $query->orderByDesc('withdrawal_id');
        }

        $withdrawals = $query
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString()
            ->through(fn (WalletWithdrawal $withdrawal) => $this->presentAdmin($withdrawal));

        if ($request->header('X-Inertia') || ! $request->wantsJson()) {
            return Inertia::render('Admin/WalletWithdrawals/Index', [
                'withdrawals' => $withdrawals,
                'filters' => [
                    'status' => $filters['status'] ?? WalletWithdrawal::STATUS_PENDING,
                    'code' => $filters['code'] ?? '',
                ],
                'statusOptions' => $this->statusOptions(),
                'statusCounts' => $this->statusCounts(),
                'server_time' => now()->toIso8601String(),
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => $withdrawals->getCollection(),
            'pagination' => [
                'current_page' => $withdrawals->currentPage(),
                'last_page' => $withdrawals->lastPage(),
                'per_page' => $withdrawals->perPage(),
                'total' => $withdrawals->total(),
                'from' => $withdrawals->firstItem(),
                'to' => $withdrawals->lastItem(),
            ],
            'statusCounts' => $this->statusCounts(),
            'filters' => [
                'status' => $filters['status'] ?? WalletWithdrawal::STATUS_PENDING,
                'code' => $filters['code'] ?? '',
            ],
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function show(WalletWithdrawal $withdrawal): JsonResponse
    {
        $withdrawal->load(['user:id,username,email', 'wallet', 'reviewedBy:id,username']);

        return response()->json([
            'success' => true,
            'withdrawal' => $this->presentAdmin($withdrawal),
        ]);
    }

    public function markPaid(WalletWithdrawal $withdrawal): JsonResponse
    {
        try {
            $withdrawal = $this->withdrawalService->markPaid(Auth::user(), $withdrawal);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }

        $withdrawal->load(['user:id,username,email', 'wallet', 'reviewedBy:id,username']);

        return response()->json([
            'success' => true,
            'message' => 'Withdrawal marked as paid.',
            'withdrawal' => $this->presentAdmin($withdrawal),
            'statusCounts' => $this->statusCounts(),
        ]);
    }

    public function reject(Request $request, WalletWithdrawal $withdrawal): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $withdrawal = $this->withdrawalService->reject(Auth::user(), $withdrawal, $data['reason']);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }

        $withdrawal->load(['user:id,username,email', 'wallet', 'reviewedBy:id,username']);

        return response()->json([
            'success' => true,
            'message' => 'Withdrawal rejected and the amount returned to the seller wallet.',
            'withdrawal' => $this->presentAdmin($withdrawal),
            'statusCounts' => $this->statusCounts(),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function statusOptions(): array
    {
        return [
            'pending' => 'Waiting for transfer',
            'paid' => 'Paid',
            'rejected' => 'Rejected',
            'cancelled' => 'Cancelled',
            'all' => 'All statuses',
        ];
    }

    /**
     * @return array{pending: int, paid: int, rejected: int, cancelled: int, all: int}
     */
    private function statusCounts(): array
    {
        $counts = WalletWithdrawal::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $total = (int) $counts->sum();

        return [
            'pending' => (int) ($counts[WalletWithdrawal::STATUS_PENDING] ?? 0),
            'paid' => (int) ($counts[WalletWithdrawal::STATUS_PAID] ?? 0),
            'rejected' => (int) ($counts[WalletWithdrawal::STATUS_REJECTED] ?? 0),
            'cancelled' => (int) ($counts[WalletWithdrawal::STATUS_CANCELLED] ?? 0),
            'all' => $total,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentAdmin(WalletWithdrawal $withdrawal): array
    {
        return array_merge($this->withdrawalService->present($withdrawal), [
            'user' => $withdrawal->user ? [
                'id' => $withdrawal->user->id,
                'username' => $withdrawal->user->username,
                'email' => $withdrawal->user->email,
            ] : null,
            'wallet_balance' => $withdrawal->wallet ? (float) $withdrawal->wallet->balance : null,
            'reviewed_by' => $withdrawal->reviewedBy?->username,
        ]);
    }
}
