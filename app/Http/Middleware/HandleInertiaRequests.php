<?php

namespace App\Http\Middleware;

use App\Models\Message;
use App\Models\WalletTopup;
use App\Models\WalletWithdrawal;
use App\Services\ExchangeRateService;
use App\Services\SettingsService;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        $availableRates = ExchangeRateService::getHardcodedRates();
        $availableCodes = array_keys($availableRates);

        $defaultCurrency = App::getLocale() === 'vi' ? 'VND' : 'USD';
        $sessionCurrency = strtoupper((string) $request->session()->get('currency', $defaultCurrency));
        if (! in_array($sessionCurrency, $availableCodes, true)) {
            $sessionCurrency = $availableCodes[0] ?? 'VND';
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'first_name' => $request->user()->first_name,
                    'last_name' => $request->user()->last_name,
                    'email' => $request->user()->email,
                    'username' => $request->user()->username,
                    'avatar' => $request->user()->avatar,
                    'avatar_url' => $request->user()->avatar_url,
                    'roles' => $request->user()->loadMissing('roles')->roles->map(fn ($role) => ['name' => $role->name]),
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'locale' => App::getLocale(),
            'translations' => $this->getTranslations(),
            'currency' => [
                'code' => $sessionCurrency,
                'rates' => $availableRates,
                'available' => $availableCodes,
            ],
            'csrfToken' => csrf_token(),
            'chatUnreadCount' => $this->resolveChatUnreadCount($request),
            'adminWalletQueue' => $this->resolveAdminWalletQueue($request),
            'siteContact' => [
                'email' => (string) SettingsService::get('contact.email', config('contact.email')),
                'phone' => (string) SettingsService::get('contact.phone', config('contact.phone')),
                'phone_display' => PhoneNumber::formatDisplay((string) SettingsService::get('contact.phone', config('contact.phone'))),
                'address' => (string) SettingsService::get('contact.address', config('contact.address')),
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
            ],
        ];
    }

    /**
     * Count unread one-to-one chat messages for the current user.
     */
    private function resolveChatUnreadCount(Request $request): int
    {
        $user = $request->user();

        if (! $user) {
            return 0;
        }

        return Message::query()
            ->join('conversations', 'messages.conversation_id', '=', 'conversations.id')
            ->where(function ($query) use ($user) {
                $query->where(function ($query) use ($user) {
                    $query->where('conversations.user_id', $user->id)
                        ->where('messages.sender_id', '!=', $user->id)
                        ->where(function ($query) {
                            $query->whereNull('conversations.user_last_read_at')
                                ->orWhereColumn('messages.created_at', '>', 'conversations.user_last_read_at');
                        });
                })->orWhere(function ($query) use ($user) {
                    $query->where('conversations.receiver_id', $user->id)
                        ->where('messages.sender_id', '!=', $user->id)
                        ->where(function ($query) {
                            $query->whereNull('conversations.receiver_last_read_at')
                                ->orWhereColumn('messages.created_at', '>', 'conversations.receiver_last_read_at');
                        });
                });
            })
            ->count();
    }

    /**
     * Review counts for the admin wallet queues; null for every other role.
     *
     * The top-up badge mirrors the queue's default filter (`transferred`), so
     * the number matches what the admin sees when they open the page.
     *
     * @return array{topups: int, withdrawals: int}|null
     */
    private function resolveAdminWalletQueue(Request $request): ?array
    {
        $user = $request->user();

        if (! $user || ! $user->role()->where('name->en', 'Admin')->exists()) {
            return null;
        }

        return [
            'topups' => WalletTopup::query()->where('status', WalletTopup::STATUS_TRANSFERRED)->count(),
            'withdrawals' => WalletWithdrawal::query()->where('status', WalletWithdrawal::STATUS_PENDING)->count(),
        ];
    }

    /**
     * Get translations for current locale
     */
    private function getTranslations(): array
    {
        $locale = App::getLocale();
        $path = lang_path("{$locale}.json");

        if (File::exists($path)) {
            return json_decode(File::get($path), true) ?? [];
        }

        return [];
    }
}
