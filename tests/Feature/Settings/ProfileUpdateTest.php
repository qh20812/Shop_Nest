<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed roles for proper functionality
        $this->seed(RoleSeeder::class);
    }

    public function test_trang_ho_so_duoc_hien_thi()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk();
    }

    public function test_thong_tin_ho_so_co_the_duoc_cap_nhat()
    {
        $user = User::factory()->create();
        $originalUsername = $user->username;

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'username' => 'ignored-username',
                'first_name' => 'Test',
                'last_name' => 'User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame($originalUsername, $user->username);
        $this->assertSame('Test', $user->first_name);
        $this->assertSame('User', $user->last_name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_username_with_a_dot_does_not_block_profile_update(): void
    {
        $user = User::factory()->create(['username' => 'quan.nguyen']);

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'first_name' => 'Minh',
                'last_name' => 'Quan',
                'email' => 'quan.updated@example.com',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertSame('quan.nguyen', $user->refresh()->username);
    }

    public function test_email_is_normalized_to_lowercase_before_validation(): void
    {
        $user = User::factory()->create(['email' => 'Mixed.Case@Example.com']);

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'first_name' => 'Mixed',
                'last_name' => 'Case',
                'email' => 'Mixed.Case@Example.com',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('mixed.case@example.com', $user->refresh()->email);
    }

    public function test_trang_thai_xac_minh_email_khong_thay_doi_khi_email_khong_doi()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'first_name' => 'Super',
                'last_name' => 'Admin',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_nguoi_dung_co_the_xoa_tai_khoan_cua_ho()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_phai_cung_cap_mat_khau_dung_de_xoa_tai_khoan()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->fresh());
    }
}
