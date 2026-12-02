<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Promotion;
use App\Models\PromotionCode;
use App\Models\SellerEarning;
use App\Models\User;
use App\Models\WalletWithdrawal;
use App\Services\AnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The demo seeders are what a reviewer sees first, so their output is asserted:
 * realistic order values spread over time, meaningful promotion codes, and data
 * for the seller-earning / withdrawal screens.
 */
class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    private bool $seeded = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->seeded) {
            $this->seed();
            $this->seeded = true;
        }
    }

    public function test_orders_are_spread_over_time_and_priced_realistically(): void
    {
        $orders = Order::query()->get();

        $this->assertGreaterThan(250, $orders->count());

        $average = (float) $orders->avg('total_amount');
        $this->assertGreaterThan(200_000, $average, 'Average order value is too low to look real.');
        $this->assertLessThan(3_000_000, $average, 'Average order value is unrealistically high.');

        $this->assertLessThan(
            50_000_000.0,
            (float) $orders->max('total_amount'),
            'No order should exceed the premium band (~38M).'
        );

        // Spread over several months, not a single day.
        $months = $orders->groupBy(fn (Order $order) => $order->created_at->format('Y-m'))
            ->keys();

        $this->assertGreaterThanOrEqual(3, $months->count());

        // And the current month still has revenue-bearing orders.
        $this->assertTrue(
            $orders->contains(fn (Order $order) => $order->created_at->isCurrentMonth()),
            'At least one order should be inside the current month.'
        );
    }

    public function test_promotions_have_meaningful_codes_and_names(): void
    {
        $codes = PromotionCode::query()->pluck('code');

        $this->assertContains('MUALANDAU', $codes);
        $this->assertContains('KHACHHANGTHANTHIET', $codes);
        $this->assertFalse(
            $codes->contains(fn (string $code) => preg_match('/^[A-Z0-9]{8}$/', $code) === 1 && ! str_contains($code, 'A')),
            'Random 8-character codes should be gone.'
        );

        $names = Promotion::query()->pluck('name');
        $this->assertTrue($names->contains(fn (string $name) => str_contains($name, 'Mua lần đầu')));
        $this->assertTrue($names->contains(fn (string $name) => str_contains($name, 'Khách hàng thân thiết')));
        $this->assertFalse($names->contains(fn (string $name) => str_contains($name, 'Khuyến mãi ')), 'Factory lorem names should be gone.');

        $this->assertGreaterThan(0, Promotion::query()->where('end_date', '<', now())->count(), 'One expired promotion expected.');
        $this->assertGreaterThan(0, Promotion::query()->where('start_date', '>', now())->count(), 'One upcoming promotion expected.');
    }

    public function test_seller_earnings_and_withdrawals_exist(): void
    {
        $this->assertGreaterThan(0, SellerEarning::query()->count(), 'Delivered orders should create seller earnings.');
        $this->assertGreaterThan(0, WalletWithdrawal::query()->count(), 'Withdrawal demo data should exist.');

        $this->assertGreaterThan(0, WalletWithdrawal::query()->where('status', WalletWithdrawal::STATUS_PENDING)->count());
        $this->assertGreaterThan(0, WalletWithdrawal::query()->where('status', WalletWithdrawal::STATUS_PAID)->count());
        $this->assertGreaterThan(0, WalletWithdrawal::query()->where('status', WalletWithdrawal::STATUS_REJECTED)->count());
    }

    public function test_admin_dashboard_revenue_is_not_zero(): void
    {
        $admin = User::query()->where('email', 'quan.nguyen@shopnest.vn')->firstOrFail();

        $this->actingAs($admin)->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Dashboard/Index')
                ->where('stats.total_revenue', fn ($value) => (float) $value > 0)
            );

        $kpis = app(AnalyticsService::class)->calculateKPIs();
        $this->assertGreaterThan(0, $kpis->totalRevenue);
    }
}
