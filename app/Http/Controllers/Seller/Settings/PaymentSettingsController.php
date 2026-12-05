<?php

namespace App\Http\Controllers\Seller\Settings;

use App\Http\Controllers\Controller;
use App\Support\BankDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PaymentSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $bin = $user->bank_bin ?: BankDirectory::binByName($user->bank_name);
        $accountNumber = $user->bank_account_number !== null
            ? preg_replace('/\D/', '', (string) $user->bank_account_number)
            : null;

        return Inertia::render('Seller/Settings/Payments', [
            'bank' => [
                'bank_bin' => $bin,
                'bank_name' => $bin ? BankDirectory::name($bin) : $user->bank_name,
                'account_number' => $accountNumber,
                'account_name' => $user->bank_account_name,
            ],
            'bankOptions' => BankDirectory::options(),
            'legacyBankName' => $bin === null && filled($user->bank_name) ? $user->bank_name : null,
            'settingsScope' => 'seller',
            'settingsBaseUrl' => '/seller/settings',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge([
            'account_number' => preg_replace('/\D/', '', (string) $request->input('account_number')),
        ]);

        $data = $request->validate([
            'bank_bin' => ['required', 'string', Rule::in(array_keys(BankDirectory::all()))],
            'account_number' => ['required', 'string', 'max:40', 'regex:/^[0-9]{6,40}$/'],
            'account_name' => ['required', 'string', 'max:120'],
        ]);

        $request->user()->update([
            'bank_bin' => $data['bank_bin'],
            'bank_name' => BankDirectory::name($data['bank_bin']),
            'bank_account_number' => $data['account_number'],
            'bank_account_name' => $data['account_name'],
        ]);

        return back()->with('success', 'Đã lưu tài khoản nhận tiền.');
    }
}
