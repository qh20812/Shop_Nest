<?php

namespace Tests\Browser;

use App\Models\Role;
use App\Models\SellerEarning;
use App\Models\Shop;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\WalletWithdrawal;
use App\Services\WalletService;
use Database\Seeders\RoleSeeder;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class SellerWithdrawalUiTest extends DuskTestCase
{
    private User $seller;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->seller = User::factory()->create([
            'email' => 'withdraw.seller.'.uniqid().'@example.test',
        ]);
        $this->seller->roles()->attach(Role::where('name->en', 'Seller')->firstOrFail());

        Shop::factory()->active()->create([
            'owner_id' => $this->seller->id,
            'commission_rate' => 10,
        ]);

        $wallet = app(WalletService::class)->forUser($this->seller->id);
        app(WalletService::class)->credit(
            $wallet->wallet_id,
            500_000,
            WalletTransaction::TYPE_ADJUSTMENT,
            'Dusk seed balance',
        );

        $this->admin = User::factory()->create([
            'email' => 'withdraw.admin.'.uniqid().'@example.test',
        ]);
        $this->admin->roles()->attach(Role::where('name->en', 'Admin')->firstOrFail());
    }

    protected function tearDown(): void
    {
        $walletIds = Wallet::where('user_id', $this->seller->id)->pluck('wallet_id');

        WalletTransaction::whereIn('wallet_id', $walletIds)->delete();
        WalletWithdrawal::where('user_id', $this->seller->id)->delete();
        SellerEarning::where('seller_id', $this->seller->id)->delete();
        Wallet::where('user_id', $this->seller->id)->delete();
        Shop::where('owner_id', $this->seller->id)->delete();

        $this->seller->roles()->detach();
        $this->seller->forceDelete();

        $this->admin->roles()->detach();
        $this->admin->forceDelete();

        parent::tearDown();
    }

    public function test_seller_requests_a_withdrawal_and_admin_marks_it_paid(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->seller->id)
                ->visit('/wallet')
                ->assertSee('Thu nhập và rút tiền')
                ->assertSee('Số dư khả dụng')
                ->type('#wallet-withdrawal-amount', '200000')
                ->type('#wallet-withdrawal-bank', 'Vietcombank')
                ->type('#wallet-withdrawal-account', '0123456789')
                ->type('#wallet-withdrawal-name', 'NGUYEN VAN A')
                ->press('Yêu cầu rút tiền')
                ->waitForText('Chờ chuyển khoản', 10)
                ->assertSee('Huỷ yêu cầu')
                ->assertSee('300.000');
        });

        $withdrawal = WalletWithdrawal::where('user_id', $this->seller->id)->latest('withdrawal_id')->firstOrFail();

        $this->assertSame(WalletWithdrawal::STATUS_PENDING, $withdrawal->status);
        $this->assertSame(200_000.0, (float) $withdrawal->amount);

        $this->browse(function (Browser $browser) use ($withdrawal): void {
            $browser->loginAs($this->admin->id)
                ->visit('/admin/dashboard')
                ->assertSee('Duyệt rút tiền')
                ->clickLink('Duyệt rút tiền')
                ->assertPathIs('/admin/wallet-withdrawals')
                ->assertSee($withdrawal->code)
                ->press('Duyệt')
                ->waitForText('Duyệt lệnh rút '.$withdrawal->code, 10)
                ->press('Đánh dấu đã chi trả')
                ->waitUntilMissingText('Duyệt lệnh rút '.$withdrawal->code, 10);
        });

        $this->assertSame(WalletWithdrawal::STATUS_PAID, $withdrawal->fresh()->status);

        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->seller->id)
                ->visit('/wallet')
                ->assertSee('Đã thanh toán')
                ->assertDontSee('Huỷ yêu cầu');
        });
    }
}
