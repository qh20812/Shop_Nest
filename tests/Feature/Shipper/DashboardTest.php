<?php

namespace Tests\Feature\Shipper;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_shipper_dashboard_redirects_home(): void
    {
        $this->seed(RoleSeeder::class);

        $shipper = User::factory()->create();
        $shipper->roles()->attach(Role::where('name->en', 'Shipper')->first());

        $this->actingAs($shipper)
            ->get('/shipper/dashboard')
            ->assertRedirect('/');
    }
}
