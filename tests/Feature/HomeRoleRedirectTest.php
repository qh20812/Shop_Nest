<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admins and sellers land in their workspace instead of the customer storefront,
 * while guests and customers keep getting the shop.
 */
class HomeRoleRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function attachRole(User $user, string $role): void
    {
        $user->roles()->attach(Role::where('name->en', $role)->firstOrFail()->id);
    }

    public function test_admin_is_redirected_to_the_admin_dashboard(): void
    {
        $admin = User::factory()->create();
        $this->attachRole($admin, 'Admin');

        $this->actingAs($admin)
            ->get('/')
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_seller_is_redirected_to_the_seller_dashboard(): void
    {
        $seller = User::factory()->create();
        $this->attachRole($seller, 'Seller');

        $this->actingAs($seller)
            ->get('/')
            ->assertRedirect(route('seller.dashboard'));
    }

    public function test_admin_can_still_open_the_storefront_explicitly(): void
    {
        $admin = User::factory()->create();
        $this->attachRole($admin, 'Admin');

        $this->actingAs($admin)->get('/?storefront=1')->assertOk();
    }

    public function test_customer_still_gets_the_storefront(): void
    {
        $customer = User::factory()->create();
        $this->attachRole($customer, 'Customer');

        $this->actingAs($customer)->get('/')->assertOk();
    }

    public function test_guest_gets_the_storefront(): void
    {
        $this->get('/')->assertOk();
    }
}
