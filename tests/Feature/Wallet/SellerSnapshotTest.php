<?php

namespace Tests\Feature\Wallet;

use App\Enums\ProductStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Support\SellerSnapshot;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellerSnapshotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_variant_snapshot_uses_the_shop_commission_rate(): void
    {
        [$seller, $shop] = $this->makeSeller(12.5);
        $variant = $this->makeVariant($seller, $shop, 300_000);

        $snapshot = SellerSnapshot::forVariant($variant);

        $this->assertSame($seller->id, $snapshot['seller_id']);
        $this->assertSame(12.5, $snapshot['commission_rate']);
    }

    public function test_variant_snapshot_falls_back_to_the_config_rate_without_a_shop(): void
    {
        $seller = User::factory()->create();
        $product = Product::factory()->create([
            'seller_id' => $seller->id,
            'shop_id' => null,
            'status' => ProductStatus::PUBLISHED->value,
        ]);
        $variant = ProductVariant::factory()->for($product, 'product')->create();

        $snapshot = SellerSnapshot::forVariant($variant);

        $this->assertSame($seller->id, $snapshot['seller_id']);
        $this->assertSame((float) config('marketplace.default_commission_rate'), $snapshot['commission_rate']);
    }

    public function test_discount_allocation_is_proportional_and_exact(): void
    {
        $shares = SellerSnapshot::allocateDiscount(
            [
                ['key' => 1, 'subtotal' => 600_000],
                ['key' => 2, 'subtotal' => 400_000],
            ],
            100_000,
            1_000_000,
        );

        $this->assertSame(60_000.0, $shares[1]);
        $this->assertSame(40_000.0, $shares[2]);
    }

    public function test_discount_allocation_hands_the_rounding_remainder_to_the_last_line(): void
    {
        $shares = SellerSnapshot::allocateDiscount(
            [
                ['key' => 1, 'subtotal' => 333_333],
                ['key' => 2, 'subtotal' => 333_333],
                ['key' => 3, 'subtotal' => 333_334],
            ],
            100_000,
            1_000_000,
        );

        $this->assertEqualsWithDelta(100_000, array_sum($shares), 0.001);
    }

    public function test_buy_now_order_items_snapshot_the_seller(): void
    {
        [$seller, $shop] = $this->makeSeller(9.0);
        $variant = $this->makeVariant($seller, $shop, 250_000);
        $customer = User::factory()->create();

        $response = $this->actingAs($customer)->postJson(
            route('product.buy.now', ['productId' => $variant->product_id]),
            ['variant_id' => $variant->variant_id, 'quantity' => 2]
        );

        $response->assertOk()->assertJson(['success' => true]);

        $order = Order::findOrFail((int) $response->json('order_id'));
        $item = $order->items()->firstOrFail();

        $this->assertSame($seller->id, (int) $item->seller_id);
        $this->assertSame(9.0, (float) $item->commission_rate);
    }

    /**
     * @return array{0: User, 1: Shop}
     */
    private function makeSeller(float $rate): array
    {
        $seller = User::factory()->create();
        $seller->roles()->attach(Role::where('name->en', 'Seller')->first());

        $shop = Shop::factory()->active()->create([
            'owner_id' => $seller->id,
            'commission_rate' => $rate,
        ]);

        return [$seller, $shop];
    }

    private function makeVariant(User $seller, Shop $shop, float $price): ProductVariant
    {
        $product = Product::factory()->create([
            'seller_id' => $seller->id,
            'shop_id' => $shop->id,
            'status' => ProductStatus::PUBLISHED->value,
            'is_active' => true,
        ]);

        return ProductVariant::factory()->for($product, 'product')->create([
            'price' => $price,
            'discount_price' => null,
            'stock_quantity' => 20,
        ]);
    }
}
