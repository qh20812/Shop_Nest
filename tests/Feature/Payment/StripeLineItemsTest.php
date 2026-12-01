<?php

namespace Tests\Feature\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Payments\Gateways\StripeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Stripe\StripeClient;
use Tests\TestCase;

class StripeLineItemsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.stripe.currency' => 'VND']);
    }

    #[Test]
    public function line_items_match_the_order_total_without_shipping_or_discount(): void
    {
        $order = $this->makeOrder();

        $payload = $this->gateway()->buildSessionPayload($order);

        $this->assertSame(500_000, $this->gateway()->lineItemsTotal($payload['line_items']));
        $this->assertArrayNotHasKey('discounts', $payload);
    }

    #[Test]
    public function shipping_fee_is_charged_as_its_own_line(): void
    {
        $order = $this->makeOrder([
            'shipping_fee' => 30_000,
            'total_amount' => 530_000,
        ]);

        $payload = $this->gateway()->buildSessionPayload($order);
        $names = array_column(array_column($payload['line_items'], 'price_data'), 'product_data');
        $names = array_column($names, 'name');

        $this->assertContains('Shipping fee', $names);
        $this->assertSame(530_000, $this->gateway()->lineItemsTotal($payload['line_items']));
    }

    #[Test]
    public function promotion_discount_is_applied_as_a_coupon(): void
    {
        $order = $this->makeOrder([
            'shipping_fee' => 30_000,
            'discount_amount' => 50_000,
            'total_amount' => 480_000,
        ]);

        $payload = $this->gateway()->buildSessionPayload($order);

        $this->assertSame(
            'coupon_discount_50000',
            $payload['discounts'][0]['coupon'] ?? null
        );
        $this->assertSame(530_000, $this->gateway()->lineItemsTotal($payload['line_items']));
        $this->assertSame(
            480_000,
            $this->gateway()->lineItemsTotal($payload['line_items']) - 50_000
        );
    }

    #[Test]
    public function discount_larger_than_the_items_is_capped_at_the_line_total(): void
    {
        $order = $this->makeOrder([
            'shipping_fee' => 30_000,
            'discount_amount' => 500_000,
            'total_amount' => 30_000,
        ]);

        $payload = $this->gateway()->buildSessionPayload($order);

        $this->assertSame('coupon_discount_500000', $payload['discounts'][0]['coupon'] ?? null);
        $this->assertSame(30_000, $this->gateway()->lineItemsTotal($payload['line_items']) - 500_000);
    }

    #[Test]
    public function free_orders_do_not_create_a_checkout_session(): void
    {
        $order = $this->makeOrder([
            'discount_amount' => 500_000,
            'total_amount' => 0,
        ]);

        $this->expectException(InvalidArgumentException::class);

        $this->gateway()->buildSessionPayload($order);
    }

    #[Test]
    public function vnd_amounts_are_not_multiplied_by_one_hundred(): void
    {
        $order = $this->makeOrder();

        $lineItems = $this->gateway()->buildLineItems($order);

        $this->assertSame(250_000, $lineItems[0]['price_data']['unit_amount']);
        $this->assertSame(2, $lineItems[0]['quantity']);
    }

    #[Test]
    public function a_rounding_gap_is_closed_with_an_adjustment_line(): void
    {
        $order = $this->makeOrder([
            'shipping_fee' => 30_000,
            'total_amount' => 530_001,
        ]);

        $payload = $this->gateway()->buildSessionPayload($order);

        $this->assertSame(530_001, $this->gateway()->lineItemsTotal($payload['line_items']));

        $lastLine = $payload['line_items'][count($payload['line_items']) - 1];

        $this->assertSame('Rounding adjustment', $lastLine['price_data']['product_data']['name']);
        $this->assertSame(1, $lastLine['price_data']['unit_amount']);
    }

    private function gateway(): StripeGateway
    {
        return new class(app(StripeClient::class)) extends StripeGateway
        {
            protected function createDiscountCoupon(Order $order, int $amountOff, string $currency, string $suffix): string
            {
                return 'coupon_'.$suffix.'_'.$amountOff;
            }
        };
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeOrder(array $overrides = []): Order
    {
        $product = Product::factory()->create([
            'status' => ProductStatus::PUBLISHED->value,
            'is_active' => true,
        ]);

        $variant = ProductVariant::factory()->for($product, 'product')->create([
            'price' => 250_000,
            'stock_quantity' => 10,
        ]);

        $order = Order::factory()->create(array_merge([
            'customer_id' => User::factory()->create()->id,
            'status' => OrderStatus::PENDING_CONFIRMATION->value,
            'payment_status' => PaymentStatus::UNPAID->value,
            'sub_total' => 500_000,
            'shipping_fee' => 0,
            'discount_amount' => 0,
            'total_amount' => 500_000,
            'currency' => 'VND',
            'exchange_rate' => 1,
            'total_amount_base' => 500_000,
        ], $overrides));

        OrderItem::factory()->forOrder($order)->create([
            'seller_id' => null,
            'commission_rate' => null,
            'discount_share' => 0,
            'variant_id' => $variant->variant_id,
            'quantity' => 2,
            'unit_price' => 250_000,
            'total_price' => 500_000,
        ]);

        return $order->fresh();
    }
}
