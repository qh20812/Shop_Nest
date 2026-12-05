<?php

namespace Tests\Feature\Settings;

use App\Enums\NotificationType;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Notifications\LowStockNotification;
use App\Services\NotificationService;
use App\Services\SettingsService;
use App\Services\ShipmentService;
use App\Services\WalletService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RoleSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('name->en', $role)->firstOrFail());

        return $user;
    }

    public function test_seller_settings_render_inside_the_workspace_scope(): void
    {
        $seller = $this->userWithRole('Seller');

        $this->actingAs($seller)
            ->get('/seller/settings/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Profile')
                ->where('settingsScope', 'seller')
                ->where('settingsBaseUrl', '/seller/settings'));
    }

    public function test_admin_settings_render_the_system_page(): void
    {
        $admin = $this->userWithRole('Admin');

        $this->actingAs($admin)
            ->get('/admin/settings/system')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Settings/System')
                ->where('settingsScope', 'admin')
                ->where('settingsBaseUrl', '/admin/settings'));
    }

    public function test_legacy_settings_links_redirect_sellers_and_admins_to_their_scope(): void
    {
        $seller = $this->userWithRole('Seller');
        $admin = $this->userWithRole('Admin');

        $this->actingAs($seller)
            ->get('/settings/profile')
            ->assertRedirect('/seller/settings/profile');

        $this->actingAs($seller)
            ->get('/settings/password')
            ->assertRedirect('/seller/settings/password');

        $this->actingAs($admin)
            ->get('/settings/appearance')
            ->assertRedirect('/admin/settings/appearance');

        $this->actingAs($seller)
            ->get('/seller/settings')
            ->assertRedirect('/seller/settings/profile');

        $this->actingAs($admin)
            ->get('/admin/settings')
            ->assertRedirect('/admin/settings/profile');
    }

    public function test_seller_shop_page_moved_into_the_settings_tab(): void
    {
        $seller = $this->userWithRole('Seller');
        Shop::factory()->create(['owner_id' => $seller->id]);

        $this->actingAs($seller)
            ->get('/seller/shop')
            ->assertRedirect('/seller/settings/shop');

        $this->actingAs($seller)
            ->get('/seller/settings/shop')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Seller/Shop/Edit')
                ->where('settingsScope', 'seller'));
    }

    public function test_customers_cannot_open_seller_settings(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get('/seller/settings/profile')
            ->assertRedirect(route('home'));
    }

    public function test_seller_profile_update_redirects_back_to_the_seller_scope(): void
    {
        $seller = $this->userWithRole('Seller');

        $this->actingAs($seller)
            ->patch('/seller/settings/profile', [
                'username' => 'seller_settings',
                'first_name' => 'Sell',
                'last_name' => 'Er',
                'email' => 'seller-settings@example.com',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/seller/settings/profile');
    }

    public function test_seller_can_save_the_payout_bank_account(): void
    {
        $seller = $this->userWithRole('Seller');

        $this->actingAs($seller)
            ->put('/seller/settings/payments', [
                'bank_bin' => '970436',
                'account_number' => '0123456789',
                'account_name' => 'NGUYEN VAN A',
            ])
            ->assertSessionHasNoErrors();

        $seller->refresh();

        $this->assertSame('970436', $seller->bank_bin);
        $this->assertSame('Vietcombank', $seller->bank_name);
        $this->assertSame('0123456789', $seller->bank_account_number);
        $this->assertSame('NGUYEN VAN A', $seller->bank_account_name);
    }

    public function test_withdrawal_request_updates_the_saved_payout_account(): void
    {
        $seller = $this->userWithRole('Seller');
        $wallet = app(WalletService::class)->forUser($seller->id);
        app(WalletService::class)->credit($wallet->wallet_id, 500_000, WalletTransaction::TYPE_ADJUSTMENT, 'Test balance');

        $this->actingAs($seller)
            ->postJson('/wallet/withdrawals', [
                'amount' => 200_000,
                'bank_name' => 'Techcombank',
                'account_number' => '987654321',
                'account_name' => 'TRAN THI B',
            ])
            ->assertCreated();

        $seller->refresh();

        $this->assertSame('Techcombank', $seller->bank_name);
        $this->assertSame('987654321', $seller->bank_account_number);
        $this->assertSame('TRAN THI B', $seller->bank_account_name);
    }

    public function test_withdrawal_request_normalizes_a_spaced_bank_account_number(): void
    {
        $seller = $this->userWithRole('Seller');
        $wallet = app(WalletService::class)->forUser($seller->id);
        app(WalletService::class)->credit($wallet->wallet_id, 500_000, WalletTransaction::TYPE_ADJUSTMENT, 'Test balance');

        $this->actingAs($seller)
            ->postJson('/wallet/withdrawals', [
                'amount' => 200_000,
                'bank_name' => 'Techcombank',
                'account_number' => '987 654 321',
                'account_name' => 'TRAN THI B',
            ])
            ->assertCreated();

        $this->assertSame('987654321', $seller->refresh()->bank_account_number);
    }

    public function test_admin_system_page_clears_a_legacy_bank_bin(): void
    {
        $admin = $this->userWithRole('Admin');
        SettingsService::put('wallet.vietqr.bank_bin', 'LEGACY-BIN', 'string', 'wallet');

        $this->actingAs($admin)
            ->get('/admin/settings/system')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('values.vietqr.bank_bin', '')
                ->where('legacyBankBin', 'LEGACY-BIN'));
    }

    public function test_notification_switches_disable_in_app_and_email_channels(): void
    {
        $seller = $this->userWithRole('Seller');

        $this->actingAs($seller)
            ->put('/seller/settings/notifications', [
                'preferences' => [
                    'low_stock' => false,
                    'earnings' => false,
                    'payouts' => false,
                    'shop_status' => false,
                ],
            ])
            ->assertSessionHasNoErrors();

        $seller->refresh();
        $this->assertFalse($seller->wantsNotification('low_stock'));
        $this->assertFalse($seller->wantsNotification('earnings'));

        $this->assertNull(NotificationService::sendToUser(
            $seller,
            'Earnings credited',
            'Test',
            NotificationType::SELLER_PAYMENT_RECEIVED,
        ));

        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame([], (new LowStockNotification(new ProductVariant))->via($seller));
    }

    public function test_admin_can_save_system_settings_and_rewrite_shop_commission(): void
    {
        $admin = $this->userWithRole('Admin');

        Shop::factory()->create(['commission_rate' => 5]);
        Shop::factory()->create(['commission_rate' => 20]);

        $this->actingAs($admin)
            ->put('/admin/settings/system', $this->systemPayload([
                'commission_rate' => 12.5,
                'providers' => [
                    'jnt' => ['enabled' => true, 'tracking_url' => 'https://carrier.test/{tracking}'],
                    'ghn' => ['enabled' => false, 'tracking_url' => ''],
                    'viettel_post' => ['enabled' => true, 'tracking_url' => ''],
                    'vnpost' => ['enabled' => true, 'tracking_url' => ''],
                    'other' => ['enabled' => true, 'tracking_url' => ''],
                ],
                'contact' => [
                    'email' => 'help@example.com',
                    'phone' => '0900 000 000',
                    'address' => '1 Test Street',
                ],
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame(12.5, (float) config('marketplace.default_commission_rate'));
        $this->assertSame('help@example.com', SettingsService::get('contact.email'));
        $this->assertSame(2, Shop::query()->where('commission_rate', 12.5)->count());
        $this->assertArrayNotHasKey('ghn', app(ShipmentService::class)->providers());
        $this->assertArrayHasKey('jnt', app(ShipmentService::class)->providers());
    }

    public function test_admin_system_settings_require_at_least_one_enabled_carrier(): void
    {
        $admin = $this->userWithRole('Admin');

        $response = $this->actingAs($admin)
            ->put('/admin/settings/system', $this->systemPayload([
                'providers' => [
                    'jnt' => ['enabled' => false, 'tracking_url' => ''],
                    'ghn' => ['enabled' => false, 'tracking_url' => ''],
                    'viettel_post' => ['enabled' => false, 'tracking_url' => ''],
                    'vnpost' => ['enabled' => false, 'tracking_url' => ''],
                    'other' => ['enabled' => false, 'tracking_url' => ''],
                ],
            ]));

        $response->assertSessionHasErrors('providers');
    }

    public function test_system_settings_are_hydrated_into_config_on_boot(): void
    {
        SettingsService::put('contact.email', 'boot@example.com', 'string', 'contact');

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/settings/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('siteContact.email', 'boot@example.com'));
    }

    public function test_seller_settings_accept_international_phone_numbers(): void
    {
        $seller = $this->userWithRole('Seller');

        $this->actingAs($seller)
            ->patch('/seller/settings/profile', [
                'username' => 'seller_phone',
                'first_name' => 'Sell',
                'last_name' => 'Er',
                'email' => 'seller-phone@example.com',
                'phone_country' => 'US',
                'phone_number' => '4155552671',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/seller/settings/profile');

        $seller->refresh();

        $this->assertSame('+14155552671', $seller->phone_number);
        $this->assertSame('US', $seller->phone_country);

        $this->actingAs($seller)
            ->get('/seller/settings/profile')
            ->assertInertia(fn (Assert $page) => $page
                ->where('user.phone_country', 'US')
                ->where('user.phone_local', '4155552671'));
    }

    public function test_admin_can_search_sellers_for_the_inventory_filter(): void
    {
        $admin = $this->userWithRole('Admin');
        $seller = $this->userWithRole('Seller');
        $seller->update(['first_name' => 'Nguyen', 'last_name' => 'Searchable']);

        $this->actingAs($admin)
            ->getJson('/admin/inventory/sellers?search=Searchable')
            ->assertOk()
            ->assertJsonPath('data.0.value', (string) $seller->id)
            ->assertJsonPath('data.0.label', 'Nguyen Searchable');
    }

    public function test_admin_can_search_variants_of_a_product(): void
    {
        $admin = $this->userWithRole('Admin');
        $seller = $this->userWithRole('Seller');
        $product = Product::factory()->create(['seller_id' => $seller->id]);
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->product_id,
            'variant_name' => 'Ocean Blue',
            'sku' => 'OCEAN-1',
        ]);

        $this->actingAs($admin)
            ->getJson("/admin/inventory/{$product->product_id}/variants?search=Ocean")
            ->assertOk()
            ->assertJsonPath('data.0.value', (string) $variant->variant_id)
            ->assertJsonPath('data.0.label', 'Ocean Blue');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function systemPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'commission_rate' => 10,
            'vietqr' => [
                'bank_bin' => '970407',
                'bank_name' => 'Techcombank',
                'account_no' => '0123456789',
                'account_name' => 'SHOPNEST',
            ],
            'topup' => ['min_amount' => 10000, 'max_amount' => 50000000],
            'withdrawal' => ['min_amount' => 50000, 'max_amount' => 100000000],
            'contact' => [
                'email' => 'support@shopnest.id.vn',
                'phone' => '1900 6886',
                'address' => 'Test address',
            ],
            'providers' => [
                'jnt' => ['enabled' => true, 'tracking_url' => ''],
                'ghn' => ['enabled' => true, 'tracking_url' => ''],
                'viettel_post' => ['enabled' => true, 'tracking_url' => ''],
                'vnpost' => ['enabled' => true, 'tracking_url' => ''],
                'other' => ['enabled' => true, 'tracking_url' => ''],
            ],
        ], $overrides);
    }
}
