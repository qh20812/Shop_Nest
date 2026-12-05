<?php

namespace App\Http\Controllers\Seller\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationSettingsController extends Controller
{
    /**
     * One switch turns off both the in-app row and the queued email.
     */
    public const KEYS = ['low_stock', 'earnings', 'payouts', 'shop_status'];

    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Seller/Settings/Notifications', [
            'preferences' => collect(self::KEYS)
                ->mapWithKeys(fn (string $key) => [$key => $user->wantsNotification($key)])
                ->all(),
            'settingsScope' => 'seller',
            'settingsBaseUrl' => '/seller/settings',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'preferences' => ['required', 'array'],
            'preferences.low_stock' => ['boolean'],
            'preferences.earnings' => ['boolean'],
            'preferences.payouts' => ['boolean'],
            'preferences.shop_status' => ['boolean'],
        ]);

        $preferences = collect(self::KEYS)
            ->mapWithKeys(fn (string $key) => [$key => (bool) ($data['preferences'][$key] ?? true)])
            ->all();

        $request->user()->update(['notification_preferences' => $preferences]);

        return back()->with('success', 'Đã lưu lựa chọn thông báo.');
    }
}
