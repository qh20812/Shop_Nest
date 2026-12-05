<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSystemSettingsRequest;
use App\Models\Shop;
use App\Services\SettingsService;
use App\Support\BankDirectory;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingsController extends Controller
{
    private const COMMISSION_KEY = 'marketplace.default_commission_rate';

    public function edit(): Response
    {
        $storedBin = (string) SettingsService::get('wallet.vietqr.bank_bin', config('wallet.vietqr.bank_bin'));
        $storedBankName = (string) SettingsService::get('wallet.vietqr.bank_name', config('wallet.vietqr.bank_name'));
        $validBin = BankDirectory::find($storedBin) !== null;

        return Inertia::render('Admin/Settings/System', [
            'values' => [
                'commission_rate' => (float) SettingsService::get(
                    self::COMMISSION_KEY,
                    config(self::COMMISSION_KEY, 10),
                ),
                'vietqr' => [
                    'bank_bin' => $validBin ? $storedBin : '',
                    'bank_name' => $storedBankName,
                    'account_no' => (string) SettingsService::get('wallet.vietqr.account_no', config('wallet.vietqr.account_no')),
                    'account_name' => (string) SettingsService::get('wallet.vietqr.account_name', config('wallet.vietqr.account_name')),
                ],                'topup' => [
                    'min_amount' => (float) SettingsService::get('wallet.topup.min_amount', config('wallet.topup.min_amount')),
                    'max_amount' => (float) SettingsService::get('wallet.topup.max_amount', config('wallet.topup.max_amount')),
                ],
                'withdrawal' => [
                    'min_amount' => (float) SettingsService::get('wallet.withdrawal.min_amount', config('wallet.withdrawal.min_amount')),
                    'max_amount' => (float) SettingsService::get('wallet.withdrawal.max_amount', config('wallet.withdrawal.max_amount')),
                ],
                'contact' => [
                    'email' => (string) SettingsService::get('contact.email', config('contact.email')),
                    'phone' => (string) SettingsService::get('contact.phone', config('contact.phone')),
                    'phone_country' => PhoneNumber::split((string) SettingsService::get('contact.phone', config('contact.phone')))['country'],
                    'phone_local' => PhoneNumber::split((string) SettingsService::get('contact.phone', config('contact.phone')))['local'],
                    'address' => (string) SettingsService::get('contact.address', config('contact.address')),
                ],
            ],
            'providers' => $this->providers(),
            'bankOptions' => BankDirectory::options(),
            'legacyBankBin' => $validBin ? null : ($storedBin !== '' ? $storedBin : null),
            'legacyBankName' => $validBin ? null : ($storedBankName !== '' ? $storedBankName : null),
            'shopsCount' => Shop::query()->count(),
            'settingsScope' => 'admin',
            'settingsBaseUrl' => '/admin/settings',
        ]);
    }

    public function update(UpdateSystemSettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $previousCommission = (float) SettingsService::get(
            self::COMMISSION_KEY,
            config(self::COMMISSION_KEY, 10),
        );
        $commission = round((float) $data['commission_rate'], 2);

        $entries = [
            ['key' => self::COMMISSION_KEY, 'value' => $commission, 'type' => 'float', 'group' => 'commission'],

            ['key' => 'wallet.vietqr.bank_bin', 'value' => $data['vietqr']['bank_bin'], 'group' => 'wallet'],
            ['key' => 'wallet.vietqr.bank_name', 'value' => BankDirectory::name($data['vietqr']['bank_bin']) ?? '', 'group' => 'wallet'],
            ['key' => 'wallet.vietqr.account_no', 'value' => $data['vietqr']['account_no'] ?? '', 'group' => 'wallet'],
            ['key' => 'wallet.vietqr.account_name', 'value' => $data['vietqr']['account_name'] ?? '', 'group' => 'wallet'],
            ['key' => 'wallet.topup.min_amount', 'value' => (float) $data['topup']['min_amount'], 'type' => 'float', 'group' => 'wallet'],
            ['key' => 'wallet.topup.max_amount', 'value' => (float) $data['topup']['max_amount'], 'type' => 'float', 'group' => 'wallet'],
            ['key' => 'wallet.withdrawal.min_amount', 'value' => (float) $data['withdrawal']['min_amount'], 'type' => 'float', 'group' => 'wallet'],
            ['key' => 'wallet.withdrawal.max_amount', 'value' => (float) $data['withdrawal']['max_amount'], 'type' => 'float', 'group' => 'wallet'],

            ['key' => 'contact.email', 'value' => $data['contact']['email'] ?? '', 'group' => 'contact'],
            ['key' => 'contact.phone', 'value' => $data['contact']['phone'] ?? '', 'group' => 'contact'],
            ['key' => 'contact.address', 'value' => $data['contact']['address'] ?? '', 'group' => 'contact'],
        ];

        foreach (array_keys(config('shipping.providers', [])) as $key) {
            $provider = $data['providers'][$key] ?? ['enabled' => false, 'tracking_url' => ''];

            $entries[] = [
                'key' => "shipping.providers.{$key}.enabled",
                'value' => (bool) ($provider['enabled'] ?? false),
                'type' => 'bool',
                'group' => 'shipping',
            ];
            $entries[] = [
                'key' => "shipping.providers.{$key}.tracking_url",
                'value' => $provider['tracking_url'] ?? null,
                'group' => 'shipping',
            ];
        }

        SettingsService::putMany($entries);
        SettingsService::applyToConfig();

        if (abs($previousCommission - $commission) > 0.0001) {
            $shops = Shop::query()->count();

            Shop::query()->update(['commission_rate' => $commission]);

            Log::info('settings.commission_rate.updated', [
                'admin_id' => $request->user()?->id,
                'previous' => $previousCommission,
                'current' => $commission,
                'shops_updated' => $shops,
            ]);
        }

        return back()->with('success', 'Đã lưu cài đặt hệ thống.');
    }

    /**
     * @return list<array{key: string, label: string, enabled: bool, tracking_url: string, requires_name: bool}>
     */
    private function providers(): array
    {
        return collect(config('shipping.providers', []))
            ->map(fn (array $provider, string $key) => [
                'key' => $key,
                'label' => (string) ($provider['label'] ?? $key),
                'enabled' => (bool) ($provider['enabled'] ?? true),
                'tracking_url' => (string) ($provider['tracking_url'] ?? ''),
                'requires_name' => (bool) ($provider['requires_name'] ?? false),
            ])
            ->values()
            ->all();
    }
}
