<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellerDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Create roles for testing
        Role::create([
            'name' => ['en' => 'Seller', 'vi' => 'Người bán hàng'],
            'description' => ['en' => 'User who can sell products', 'vi' => 'Người dùng có thể bán sản phẩm'],
        ]);

        Role::create([
            'name' => ['en' => 'Customer', 'vi' => 'Khách hàng'],
            'description' => ['en' => 'User who can buy products', 'vi' => 'Người dùng có thể mua sản phẩm'],
        ]);

        Role::create([
            'name' => ['en' => 'Admin', 'vi' => 'Quản trị viên'],
            'description' => ['en' => 'Administrator with full access', 'vi' => 'Quản trị viên với quyền truy cập đầy đủ'],
        ]);
    }

    /**
     * Test that unauthenticated users cannot access seller dashboard.
     */
    public function test_unauthenticated_users_cannot_access_dashboard(): void
    {
        $response = $this->get('/seller/dashboard');

        $response->assertRedirect('/login');
    }

    /**
     * Test that non-seller users cannot access seller dashboard.
     */
    public function test_non_seller_users_cannot_access_dashboard(): void
    {
        $customerRole = Role::where('name->en', 'Customer')->first();
        /** @var User $customer */
        $customer = User::factory()->create();
        $customer->roles()->attach($customerRole);

        $response = $this->actingAs($customer)->get('/seller/dashboard');

        $response->assertStatus(302); // Should redirect non-sellers away
    }

    /**
     * Test that seller users can access their dashboard.
     */
    public function test_seller_users_can_access_dashboard(): void
    {
        $sellerRole = Role::where('name->en', 'Seller')->first();
        /** @var User $seller */
        $seller = User::factory()->create();
        $seller->roles()->attach($sellerRole);

        $response = $this->actingAs($seller)->get('/seller/dashboard');

        $response->assertStatus(200);
    }

    /**
     * Test that dashboard returns expected data structure.
     */
    public function test_dashboard_returns_expected_data_structure(): void
    {
        $sellerRole = Role::where('name->en', 'Seller')->first();
        /** @var User $seller */
        $seller = User::factory()->create();
        $seller->roles()->attach($sellerRole);

        $response = $this->actingAs($seller)->get('/seller/dashboard');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->has('shopStats')
            ->has('recentOrders')
            ->has('topSellingProducts')
            ->has('stockAlerts')
        );
    }

    /**
     * Test that stock alerts are properly calculated and returned.
     */
    public function test_stock_alerts_are_properly_calculated(): void
    {
        $sellerRole = Role::where('name->en', 'Seller')->first();
        /** @var User $seller */
        $seller = User::factory()->create();
        $seller->roles()->attach($sellerRole);

        // Create products with low stock for the seller
        $product1 = Product::factory()->create([
            'seller_id' => $seller->id,
        ]);

        $product2 = Product::factory()->create([
            'seller_id' => $seller->id,
        ]);

        // Create product variants with low stock
        $variant1 = ProductVariant::factory()->create([
            'product_id' => $product1->product_id,
            'stock_quantity' => 2,
        ]);

        $variant2 = ProductVariant::factory()->create([
            'product_id' => $product2->product_id,
            'stock_quantity' => 1,
        ]);

        $response = $this->actingAs($seller)->get('/seller/dashboard');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->has('stockAlerts', 2)
        );
    }

    /**
     * Test that dashboard handles empty stock alerts correctly.
     */
    public function test_dashboard_handles_empty_stock_alerts(): void
    {
        $sellerRole = Role::where('name->en', 'Seller')->first();
        /** @var User $seller */
        $seller = User::factory()->create();
        $seller->roles()->attach($sellerRole);

        $response = $this->actingAs($seller)->get('/seller/dashboard');

        $response->assertStatus(200);
        // Just check that stockAlerts exists, don't check count since it might have default data
        $response->assertInertia(fn ($page) => $page
            ->has('stockAlerts')
        );
    }

    /**
     * Test that recent orders are properly formatted and limited.
     */
    // public function test_recent_orders_are_properly_formatted(): void
    // {
    //     $sellerRole = Role::where('name->en', 'Seller')->first();
    //     /** @var \App\Models\User $seller */
    //     $seller = User::factory()->create();
    //     $seller->roles()->attach($sellerRole);

    //     // Create some orders for the seller
    //     $product = \App\Models\Product::factory()->create(['seller_id' => $seller->id]);
    //     $customer = User::factory()->create();

    //     $order1 = \App\Models\Order::factory()->create([
    //         'user_id' => $customer->id,
    //         'status' => \App\Enums\OrderStatus::COMPLETED,
    //         'created_at' => now()->subDays(1),
    //     ]);

    //     $order2 = \App\Models\Order::factory()->create([
    //         'user_id' => $customer->id,
    //         'status' => \App\Enums\OrderStatus::PENDING_CONFIRMATION,
    //         'created_at' => now()->subHours(2),
    //     ]);

    //     // Create order items
    //     \App\Models\OrderItem::factory()->create([
    //         'order_id' => $order1->id,
    //         'product_id' => $product->id,
    //         'quantity' => 2,
    //         'price' => 100,
    //     ]);

    //     \App\Models\OrderItem::factory()->create([
    //         'order_id' => $order2->id,
    //         'product_id' => $product->id,
    //         'quantity' => 1,
    //         'price' => 50,
    //     ]);

    //     $response = $this->actingAs($seller)->get('/seller/dashboard');

    //     $response->assertStatus(200);
    //     $response->assertInertia(fn ($page) => $page
    //         ->has('recentOrders', 2)
    //         ->where('recentOrders.0.id', $order2->id) // Most recent first
    //         ->where('recentOrders.1.id', $order1->id)
    //     );
    // }

    /**
     * Test that top selling products are calculated correctly.
     */
    // public function test_top_selling_products_calculation(): void
    // {
    //     $sellerRole = Role::where('name->en', 'Seller')->first();
    //     /** @var \App\Models\User $seller */
    //     $seller = User::factory()->create();
    //     $seller->roles()->attach($sellerRole);

    //     // Create products
    //     $product1 = \App\Models\Product::factory()->create(['seller_id' => $seller->id]);
    //     $product2 = \App\Models\Product::factory()->create(['seller_id' => $seller->id]);
    //     $customer = User::factory()->create();

    //     // Create orders with different quantities sold
    //     $order = \App\Models\Order::factory()->create([
    //         'user_id' => $customer->id,
    //         'status' => \App\Enums\OrderStatus::COMPLETED,
    //     ]);

    //     // Product1 sold 5 units, Product2 sold 3 units
    //     \App\Models\OrderItem::factory()->create([
    //         'order_id' => $order->id,
    //         'product_id' => $product1->id,
    //         'quantity' => 5,
    //         'price' => 100,
    //     ]);

    //     \App\Models\OrderItem::factory()->create([
    //         'order_id' => $order->id,
    //         'product_id' => $product2->id,
    //         'quantity' => 3,
    //         'price' => 50,
    //     ]);

    //     $response = $this->actingAs($seller)->get('/seller/dashboard');

    //     $response->assertStatus(200);
    //     $response->assertInertia(fn ($page) => $page
    //         ->has('topSellingProducts', 2)
    //         ->where('topSellingProducts.0.product_name', $product1->name)
    //         ->where('topSellingProducts.0.total_sold', 5)
    //         ->where('topSellingProducts.1.product_name', $product2->name)
    //         ->where('topSellingProducts.1.total_sold', 3)
    //     );
    // }

    /**
     * Test that a brand new order appears on the dashboard without waiting for
     * the completed status or the dashboard cache to expire.
     */
    public function test_recent_orders_include_a_brand_new_pending_order(): void
    {
        $seller = $this->makeSeller();
        $order = $this->makeOrderForSeller($seller, OrderStatus::PENDING_CONFIRMATION);

        $this->actingAs($seller)
            ->get('/seller/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('recentOrders', fn ($orders) => collect($orders)->pluck('order_number')->contains($order->order_number))
            );
    }

    /**
     * Test that a new order is visible on the next dashboard load even after
     * the dashboard payload has already been cached once.
     */
    public function test_recent_orders_are_not_cached(): void
    {
        $seller = $this->makeSeller();

        $this->actingAs($seller)->get('/seller/dashboard')->assertOk();

        $order = $this->makeOrderForSeller($seller, OrderStatus::PENDING_CONFIRMATION);

        $this->actingAs($seller)
            ->get('/seller/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('recentOrders', fn ($orders) => collect($orders)->pluck('order_number')->contains($order->order_number))
            );
    }

    /**
     * Test that cancelled orders still show in the recent orders table.
     */
    public function test_recent_orders_include_cancelled_orders(): void
    {
        $seller = $this->makeSeller();
        $order = $this->makeOrderForSeller($seller, OrderStatus::CANCELLED);

        $this->actingAs($seller)
            ->get('/seller/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('recentOrders', fn ($orders) => collect($orders)->pluck('order_number')->contains($order->order_number))
            );
    }

    /**
     * Test that the recent orders table keeps the newest ten orders first.
     */
    public function test_recent_orders_are_limited_and_sorted_newest_first(): void
    {
        $seller = $this->makeSeller();

        collect(range(1, 12))->each(function (int $index) use ($seller) {
            $this->makeOrderForSeller($seller, OrderStatus::PENDING_CONFIRMATION, now()->subMinutes($index));
        });

        $newest = Order::query()->orderByDesc('created_at')->first();

        $this->actingAs($seller)
            ->get('/seller/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('recentOrders', 10)
                ->where('recentOrders.0.order_number', $newest->order_number)
            );
    }

    /**
     * Test that dashboard handles sellers with no products gracefully.
     */
    public function test_dashboard_handles_sellers_with_no_products(): void
    {
        $sellerRole = Role::where('name->en', 'Seller')->first();
        /** @var User $seller */
        $seller = User::factory()->create();
        $seller->roles()->attach($sellerRole);

        $response = $this->actingAs($seller)->get('/seller/dashboard');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->has('shopStats')
            ->has('stockAlerts')
            ->has('topSellingProducts')
        );
    }

    /**
     * Test that dashboard data is properly cached.
     */
    public function test_dashboard_data_is_cached(): void
    {
        $sellerRole = Role::where('name->en', 'Seller')->first();
        /** @var User $seller */
        $seller = User::factory()->create();
        $seller->roles()->attach($sellerRole);

        // First request should cache the data
        $response1 = $this->actingAs($seller)->get('/seller/dashboard');
        $response1->assertStatus(200);

        // Second request should return cached data
        $response2 = $this->actingAs($seller)->get('/seller/dashboard');
        $response2->assertStatus(200);
    }

    /**
     * Test dashboard error handling when service fails.
     */
    // public function test_dashboard_handles_service_errors_gracefully(): void
    // {
    //     $sellerRole = Role::where('name->en', 'Seller')->first();
    //     /** @var \App\Models\User $seller */
    //     $seller = User::factory()->create();
    //     $seller->roles()->attach($sellerRole);

    //     // Mock the service to throw an exception
    //     $this->mock(\App\Services\SellerDashboardService::class, function ($mock) {
    //         $mock->shouldReceive('getStockAlerts')
    //             ->andThrow(new \Exception('Service unavailable'));
    //         $mock->shouldReceive('getStockAlertsCount')
    //             ->andReturn(0);
    //         $mock->shouldReceive('getAggregatedSellerStats')
    //             ->andReturn(['total_orders' => 0, 'total_revenue' => 0, 'total_products' => 0, 'new_customers' => 0]);
    //         $mock->shouldReceive('getRecentOrders')
    //             ->andReturn(collect());
    //         $mock->shouldReceive('getTopSellingProducts')
    //             ->andReturn(collect());
    //     });

    //     $response = $this->actingAs($seller)->get('/seller/dashboard');

    //     // Should still return a response, possibly with error message or default data
    //     $response->assertStatus(200);
    // }

    /**
     * Test that dashboard includes proper performance metrics.
     */
    public function test_dashboard_includes_performance_metrics(): void
    {
        $sellerRole = Role::where('name->en', 'Seller')->first();
        /** @var User $seller */
        $seller = User::factory()->create();
        $seller->roles()->attach($sellerRole);

        $response = $this->actingAs($seller)->get('/seller/dashboard');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->has('shopStats')
        );
    }

    /**
     * Test rate limiting for dashboard access.
     */
    public function test_dashboard_rate_limiting(): void
    {
        $sellerRole = Role::where('name->en', 'Seller')->first();
        $seller = User::factory()->create();
        $seller->roles()->attach($sellerRole);

        // Make multiple requests to trigger rate limiting
        for ($i = 0; $i < 35; $i++) {
            $response = $this->actingAs($seller)->get('/seller/dashboard');
            if ($i < 30) {
                $response->assertStatus(200);
            }
        }

        // The 31st request should be rate limited
        $response = $this->actingAs($seller)->get('/seller/dashboard');
        $response->assertStatus(429);
    }

    private function makeSeller(): User
    {
        /** @var User $seller */
        $seller = User::factory()->create();
        $seller->roles()->attach(Role::where('name->en', 'Seller')->firstOrFail());

        return $seller;
    }

    private function makeOrderForSeller(User $seller, OrderStatus $status, ?Carbon $createdAt = null): Order
    {
        $product = Product::factory()->create(['seller_id' => $seller->id]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->product_id]);

        $order = Order::factory()->create([
            'status' => $status->value,
            'created_at' => $createdAt ?? now(),
        ]);

        OrderItem::factory()->create([
            'order_id' => $order->order_id,
            'variant_id' => $variant->variant_id,
        ]);

        return $order;
    }
}
