<?php

namespace Tests\Feature\Wallet;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        // Real databases always hold other customers and sellers. Without them
        // the role query can look correct even when its OR is ungrouped, because
        // the pivot join has no matching row for another user's role.
        $this->makeUser('Customer');
        $this->makeUser('Seller');

        config([
            'wallet.vietqr.bank_bin' => '970407',
            'wallet.vietqr.bank_name' => 'Techcombank',
            'wallet.vietqr.account_no' => '23712299999999',
            'wallet.vietqr.account_name' => 'HUYNH NGOC QUI',
            'wallet.vietqr.template' => 'compact2',
        ]);
    }

    public function test_customer_can_open_the_wallet(): void
    {
        $this->actingAs($this->makeUser('Customer'))
            ->get(route('wallet.index'))
            ->assertOk();
    }

    public function test_seller_can_open_the_wallet(): void
    {
        $this->actingAs($this->makeUser('Seller'))
            ->get(route('wallet.index'))
            ->assertOk();
    }

    public function test_admin_is_redirected_to_the_admin_dashboard(): void
    {
        $this->actingAs($this->makeUser('Admin'))
            ->get(route('wallet.index'))
            ->assertRedirect('/admin/dashboard');
    }

    public function test_shipper_is_redirected_to_the_shipper_dashboard(): void
    {
        $this->actingAs($this->makeUser('Shipper'))
            ->get(route('wallet.index'))
            ->assertRedirect('/shipper/dashboard');
    }

    public function test_a_user_without_a_wallet_role_is_redirected_home(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('wallet.index'))
            ->assertRedirect('/');
    }

    public function test_admin_cannot_read_the_wallet_state_json(): void
    {
        $this->actingAs($this->makeUser('Admin'))
            ->getJson(route('wallet.state'))
            ->assertForbidden();
    }

    public function test_admin_cannot_create_a_topup(): void
    {
        $this->actingAs($this->makeUser('Admin'))
            ->postJson(route('wallet.topups.store'), ['amount' => 100000])
            ->assertForbidden();
    }

    public function test_shipper_cannot_create_a_topup(): void
    {
        $this->actingAs($this->makeUser('Shipper'))
            ->postJson(route('wallet.topups.store'), ['amount' => 100000])
            ->assertForbidden();
    }

    public function test_seller_can_read_the_wallet_state_json(): void
    {
        $this->actingAs($this->makeUser('Seller'))
            ->getJson(route('wallet.state'))
            ->assertOk()
            ->assertJsonPath('wallet.status', 'active');
    }

    public function test_a_customer_with_the_admin_role_can_still_use_their_wallet(): void
    {
        $user = $this->makeUser('Customer');
        $user->roles()->attach(Role::where('name->en', 'Admin')->firstOrFail());

        $this->actingAs($user)
            ->get(route('wallet.index'))
            ->assertOk();
    }

    private function makeUser(string $roleName): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('name->en', $roleName)->firstOrFail());

        return $user;
    }
}
