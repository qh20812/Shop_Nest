<?php

namespace Tests\Feature\Checkout;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\PromotionCode;
use App\Models\User;
use App\Models\UserAddress;
use App\Payments\Gateways\StripeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TestCase;

class CheckoutPromotionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_checkout_auto_applies_the_best_public_promotion(): void
    {
        [$user, $product] = $this->makeCartUser();

        $this->makePromotion([
            'type' => 1,
            'value' => 10,
            'max_discount_amount' => 100_000,
        ]);

        $best = $this->makePromotion([
            'type' => 2,
            'value' => 80_000,
        ]);

        $this->actingAs($user);

        $response = $this->get(route('checkout.index'));

        $response->assertInertia(function (Assert $page) use ($best) {
            $page->component('Customer/Checkout')
                ->where('subtotal', fn ($value) => (float) $value === 500_000.0)
                ->where('discount', fn ($value) => (float) $value === 80_000.0)
                ->where('total', fn ($value) => (float) $value === 450_000.0)
                ->where('promotion.id', $best->promotion_id)
                ->where('promotion.auto_applied', true)
                ->has('promotionOptions', 2)
                ->has('promotionIneligible', 0);
        });

        $this->assertSame(
            $best->promotion_id,
            session('cart.applied_promotion.promotion_id')
        );
    }

    public function test_checkout_disables_promotions_that_do_not_meet_their_conditions(): void
    {
        [$user] = $this->makeCartUser();

        $this->makePromotion(['min_order_amount' => 1_000_000]);

        $otherProduct = Product::factory()->create([
            'status' => ProductStatus::PUBLISHED,
            'is_active' => true,
        ]);

        $targeted = $this->makePromotion();
        $targeted->products()->attach($otherProduct->product_id);

        $this->actingAs($user);

        $response = $this->get(route('checkout.index'));

        $response->assertInertia(function (Assert $page) {
            $page->where('promotion', null)
                ->where('discount', fn ($value) => (float) $value === 0.0)
                ->has('promotionOptions', 0)
                ->has('promotionIneligible', 2)
                ->where('promotionIneligible', function ($items) {
                    $reasons = collect($items)->pluck('reason')->sort()->values()->all();

                    return $reasons === ['min_order', 'no_matching_items'];
                });
        });
    }

    public function test_checkout_disables_a_promotion_the_customer_already_used(): void
    {
        [$user] = $this->makeCartUser();

        $promotion = $this->makePromotion(['per_customer_limit' => 1]);

        $previousOrder = Order::factory()->create(['customer_id' => $user->id]);
        $previousOrder->promotions()->attach($promotion->promotion_id, [
            'discount_applied' => 10_000,
        ]);

        $this->actingAs($user);

        $this->get(route('checkout.index'))
            ->assertInertia(function (Assert $page) {
                $page->where('promotion', null)
                    ->has('promotionOptions', 0)
                    ->where('promotionIneligible.0.reason', 'per_customer');
            });
    }

    public function test_customer_can_apply_a_listed_promotion_by_id(): void
    {
        [$user] = $this->makeCartUser();

        $promotion = $this->makePromotion(['type' => 2, 'value' => 50_000]);

        $this->actingAs($user);

        $this->postJson(route('checkout.promotions.apply'), [
            'promotion_id' => $promotion->promotion_id,
        ])->assertOk()->assertJson([
            'success' => true,
            'discount' => 50_000,
            'total' => 480_000,
        ]);

        $this->assertSame($promotion->promotion_id, session('cart.applied_promotion.promotion_id'));
        $this->assertNull(session('cart.applied_promotion.promotion_code_id'));
    }

    public function test_removing_a_promotion_stops_it_from_being_auto_applied(): void
    {
        [$user] = $this->makeCartUser();

        $this->makePromotion(['type' => 2, 'value' => 50_000]);

        $this->actingAs($user);

        $this->postJson(route('checkout.promotions.remove'))
            ->assertOk()
            ->assertJson(['success' => true, 'discount' => 0]);

        $this->assertTrue((bool) session('cart.promotion_opt_out'));

        $this->get(route('checkout.index'))
            ->assertInertia(function (Assert $page) {
                $page->where('promotion', null)
                    ->where('discount', fn ($value) => (float) $value === 0.0)
                    ->where('total', fn ($value) => (float) $value === 530_000.0);
            });
    }

    public function test_store_drops_a_promotion_that_became_ineligible(): void
    {
        [$user, , $address] = $this->makeCartUser();

        $promotion = $this->makePromotion(['min_order_amount' => 1_000_000]);

        $gateway = Mockery::mock(StripeGateway::class);
        $gateway->shouldReceive('createPayment')->once()->andReturn('https://stripe.test/checkout');
        $this->app->instance(StripeGateway::class, $gateway);

        $this->actingAs($user);

        $this->withSession([
            'cart.applied_promotion' => [
                'promotion_id' => $promotion->promotion_id,
                'promotion_code_id' => null,
                'code' => null,
            ],
        ])->postJson(route('checkout.store'), [
            'provider' => 'stripe',
            'address_id' => $address->id,
        ])->assertOk()->assertJson(['success' => true]);

        $order = Order::where('customer_id', $user->id)->firstOrFail();

        $this->assertSame(0.0, (float) $order->discount_amount);
        $this->assertSame(530_000.0, (float) $order->total_amount);
        $this->assertNull(session('cart.applied_promotion'));
    }

    public function test_buy_now_checkout_auto_applies_the_best_public_promotion(): void
    {
        [$user, $order] = $this->makeBuyNowOrder();

        $promotion = $this->makePromotion(['type' => 2, 'value' => 80_000]);

        $this->actingAs($user);

        $this->get(route('buy.now.checkout.show', ['orderId' => $order->order_id]))
            ->assertInertia(function (Assert $page) use ($promotion) {
                $page->component('Customer/Checkout')
                    ->where('totals.discount_amount', fn ($value) => (float) $value === 80_000.0)
                    ->where('totals.total', fn ($value) => (float) $value === 450_000.0)
                    ->where('promotion.id', $promotion->promotion_id)
                    ->has('promotionOptions', 1);
            });

        $this->assertSame(80_000.0, (float) $order->fresh()->discount_amount);
        $this->assertSame(450_000.0, (float) $order->fresh()->total_amount);
    }

    public function test_buy_now_customer_can_change_and_remove_the_promotion(): void
    {
        [$user, $order] = $this->makeBuyNowOrder();

        $promotion = $this->makePromotion(['type' => 2, 'value' => 40_000]);

        $this->actingAs($user);

        $this->postJson(route('checkout.promotions.apply'), [
            'promotion_id' => $promotion->promotion_id,
            'order_id' => $order->order_id,
        ])->assertOk()->assertJson([
            'success' => true,
            'discount' => 40_000,
            'total' => 490_000,
        ]);

        $this->assertSame(40_000.0, (float) $order->fresh()->discount_amount);
        $this->assertDatabaseHas('order_promotion', [
            'order_id' => $order->order_id,
            'promotion_id' => $promotion->promotion_id,
        ]);

        $this->postJson(route('checkout.promotions.remove'), [
            'order_id' => $order->order_id,
        ])->assertOk()->assertJson(['success' => true]);

        $fresh = $order->fresh();

        $this->assertSame(0.0, (float) $fresh->discount_amount);
        $this->assertSame(530_000.0, (float) $fresh->total_amount);
        $this->assertDatabaseMissing('order_promotion', [
            'order_id' => $order->order_id,
            'promotion_id' => $promotion->promotion_id,
        ]);
        $this->assertTrue((bool) session("checkout.promotion_opt_out.{$order->order_id}"));
    }

    public function test_private_codes_still_apply_and_are_never_listed(): void
    {
        [$user] = $this->makeCartUser();

        $promotion = $this->makePromotion(['type' => 2, 'value' => 60_000]);
        $code = PromotionCode::factory()->create([
            'promotion_id' => $promotion->promotion_id,
            'code' => 'PRIVATE60',
            'is_active' => true,
        ]);

        $this->actingAs($user);

        $this->get(route('checkout.index'))
            ->assertInertia(function (Assert $page) {
                $page->where('promotion', null)
                    ->has('promotionOptions', 0)
                    ->has('promotionIneligible', 0);
            });

        $this->postJson(route('checkout.promotions.apply'), [
            'code' => $code->code,
        ])->assertOk()->assertJson([
            'success' => true,
            'discount' => 60_000,
        ]);

        $this->assertSame($code->promotion_code_id, session('cart.applied_promotion.promotion_code_id'));
    }

    /**
     * @return array{0: User, 1: Product, 2: UserAddress}
     */
    private function makeCartUser(): array
    {
        $user = User::factory()->create();
        $address = UserAddress::factory()->create([
            'user_id' => $user->id,
            'is_default' => true,
        ]);

        $product = Product::factory()->create([
            'status' => ProductStatus::PUBLISHED,
            'is_active' => true,
        ]);

        $variant = ProductVariant::factory()->create([
            'product_id' => $product->product_id,
            'price' => 500_000,
            'discount_price' => null,
        ]);

        CartItem::factory()
            ->for($user)
            ->for($variant, 'variant')
            ->create(['quantity' => 1]);

        return [$user, $product, $address];
    }

    /**
     * @return array{0: User, 1: Order}
     */
    private function makeBuyNowOrder(): array
    {
        $user = User::factory()->create();
        $address = UserAddress::factory()->create([
            'user_id' => $user->id,
            'is_default' => true,
        ]);

        $product = Product::factory()->create([
            'status' => ProductStatus::PUBLISHED,
            'is_active' => true,
        ]);

        $variant = ProductVariant::factory()->create([
            'product_id' => $product->product_id,
            'price' => 500_000,
            'discount_price' => null,
            'stock_quantity' => 20,
            'reserved_quantity' => 0,
        ]);

        $order = Order::factory()->create([
            'customer_id' => $user->id,
            'status' => OrderStatus::PENDING_CONFIRMATION,
            'payment_status' => PaymentStatus::UNPAID,
            'sub_total' => 500_000,
            'shipping_fee' => 30_000,
            'discount_amount' => 0,
            'total_amount' => 530_000,
            'total_amount_base' => 530_000,
            'currency' => 'VND',
            'shipping_address_id' => $address->id,
        ]);

        $order->items()->create([
            'variant_id' => $variant->variant_id,
            'quantity' => 1,
            'unit_price' => 500_000,
            'total_price' => 500_000,
            'original_currency' => 'VND',
            'original_unit_price' => 500_000,
            'original_total_price' => 500_000,
        ]);

        return [$user, $order];
    }

    private function makePromotion(array $attributes = []): Promotion
    {
        return Promotion::factory()->create(array_merge([
            'type' => 1,
            'value' => 10,
            'min_order_amount' => null,
            'max_discount_amount' => null,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(7),
            'usage_limit' => null,
            'used_count' => 0,
            'is_active' => true,
            'per_customer_limit' => null,
            'first_time_customer_only' => false,
        ], $attributes));
    }
}
