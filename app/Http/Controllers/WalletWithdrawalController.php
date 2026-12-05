<?php

namespace App\Http\Controllers;

use App\Models\WalletWithdrawal;
use App\Services\WalletWithdrawalService;
use App\Support\BankDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class WalletWithdrawalController extends Controller
{
    public function __construct(private WalletWithdrawalService $withdrawalService) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:pending,paid,rejected,cancelled'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $withdrawals = WalletWithdrawal::query()
            ->where('user_id', Auth::id())
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('withdrawal_id')
            ->paginate((int) ($filters['per_page'] ?? 15))
            ->withQueryString();

        return response()->json([
            'success' => true,
            'data' => $withdrawals->getCollection()
                ->map(fn (WalletWithdrawal $withdrawal) => $this->withdrawalService->present($withdrawal))
                ->values(),
            'pagination' => [
                'current_page' => $withdrawals->currentPage(),
                'last_page' => $withdrawals->lastPage(),
                'per_page' => $withdrawals->perPage(),
                'total' => $withdrawals->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge([
            'account_number' => preg_replace('/\D/', '', (string) $request->input('account_number')),
        ]);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'bank_bin' => ['nullable', 'string', Rule::in(array_keys(BankDirectory::all()))],
            'bank_name' => ['nullable', 'required_without:bank_bin', 'string', 'max:120'],
            'account_number' => ['required', 'string', 'max:40', 'regex:/^[0-9]{6,40}$/'],
            'account_name' => ['required', 'string', 'max:120'],
        ]);

        $bin = $data['bank_bin'] ?? BankDirectory::binByName($data['bank_name'] ?? null);
        $bankName = $bin ? BankDirectory::name($bin) : ($data['bank_name'] ?? null);

        $data['bank_bin'] = $bin;
        $data['bank_name'] = $bankName;

        try {
            $withdrawal = $this->withdrawalService->create($request->user(), (float) $data['amount'], $data);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }

        $this->withdrawalService->notifyAdmins($withdrawal);

        // Keep the payout account on the profile so the seller settings page
        // and the next withdrawal request start from the same details.
        $request->user()->update([
            'bank_bin' => $data['bank_bin'],
            'bank_name' => $data['bank_name'],
            'bank_account_number' => $data['account_number'],
            'bank_account_name' => $data['account_name'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Withdrawal requested. An admin will send the bank transfer and confirm it.',
            'withdrawal' => $this->withdrawalService->present($withdrawal),
        ], 201);
    }

    public function show(WalletWithdrawal $withdrawal): JsonResponse
    {
        $this->authorizeOwner($withdrawal);

        return response()->json([
            'success' => true,
            'withdrawal' => $this->withdrawalService->present($withdrawal),
        ]);
    }

    public function cancel(WalletWithdrawal $withdrawal): JsonResponse
    {
        $this->authorizeOwner($withdrawal);

        try {
            $withdrawal = $this->withdrawalService->cancel(Auth::user(), $withdrawal);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Withdrawal request cancelled and the amount returned to your wallet.',
            'withdrawal' => $this->withdrawalService->present($withdrawal),
        ]);
    }

    private function authorizeOwner(WalletWithdrawal $withdrawal): void
    {
        if ((int) $withdrawal->user_id !== (int) Auth::id()) {
            abort(403);
        }
    }
}
