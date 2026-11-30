<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_auth_pages_render(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));

        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Register'));

        $this->get('/forgot-password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));

        $this->get('/register/seller')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/SellerRegister'));

        $this->get('/register/shipper')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ShipperRegister'));
    }

    public function test_password_reset_page_renders_with_token(): void
    {
        $this->get('/reset-password/test-token?email=customer%40example.com')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/ResetPassword')
                ->where('email', 'customer@example.com')
                ->where('token', 'test-token'));
    }

    public function test_authenticated_auth_pages_render(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => null,
        ]);

        $this->actingAs($user)
            ->get('/verify-email')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/VerifyEmail'));

        $this->actingAs($user)
            ->get('/confirm-password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ConfirmPassword'));
    }
}
