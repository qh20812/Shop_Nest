<?php

namespace Tests\Feature\Checkout;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\FreeOrderPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FreeOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_zero_total_order_is_confirmed_without_a_gateway(): void
    {
        $product = Product::factory()->create([
            'status' => ProductStatus::PUBLISHED->value,
            'is_active' => true,
        ]);

        $variant = ProductVariant::factory()->for($product, 'product')->create([
            'price' => 250_000,
            'stock_quantity' => 10,
        ]);

        $variant->forceFill(['reserved_quantity' => 1, 'track_inventory' => true])->save();

        $order = Order::factory()->create([
            'customer_id' => User::factory()->create()->id,
            'status' => OrderStatus::PENDING_CONFIRMATION->value,
            'payment_status' => PaymentStatus::UNPAID->value,
            'payment_method' => 3,
            'sub_total' => 500_000,
            'shipping_fee' => 0,
            'discount_amount' => 500_000,
            'total_amount' => 0,
            'currency' => 'VND',
            'exchange_rate' => 1,
            'total_amount_base' => 0,
            'inventory_reserved_at' => now(),
        ]);

        OrderItem::factory()->forOrder($order)->create([
            'seller_id' => null,
            'commission_rate' => null,
            'discount_share' => 0,
            'variant_id' => $variant->variant_id,
            'quantity' => 1,
            'unit_price' => 500_000,
            'total_price' => 500_000,
        ]);

        app(FreeOrderPaymentService::class)->pay($order);

        $fresh = $order->fresh();

        $this->assertSame(PaymentStatus::PAID, $fresh->payment_status);
        $this->assertSame(OrderStatus::PROCESSING, $fresh->status);
        $this->assertNotNull($fresh->inventory_committed_at);

        $payment = Transaction::where('order_id', $order->order_id)->where('type', 'payment')->firstOrFail();
        $this->assertSame('free', $payment->gateway);
        $this->assertSame(0.0, (float) $payment->amount);

        $this->assertSame(9, (int) $variant->fresh()->stock_quantity);
        $this->assertSame(0, (int) $variant->fresh()->reserved_quantity);
    }

    public function test_paying_a_free_order_twice_is_idempotent(): void
    {
        $order = Order::factory()->create([
            'customer_id' => User::factory()->create()->id,
            'status' => OrderStatus::PENDING_CONFIRMATION->value,
            'payment_status' => PaymentStatus::UNPAID->value,
            'total_amount' => 0,
            'currency' => 'VND',
            'exchange_rate' => 1,
            'total_amount_base' => 0,
        ]);

        $service = app(FreeOrderPaymentService::class);
        $service->pay($order);
        $service->pay($order->fresh());

        $this->assertSame(1, Transaction::where('order_id', $order->order_id)->where('type', 'payment')->count());
    }
}
