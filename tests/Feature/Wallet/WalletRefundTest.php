<?php

namespace Tests\Feature\Wallet;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\RefundService;
use App\Services\WalletPaymentService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletRefundTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = User::factory()->create();
        $this->admin = User::factory()->create();

        $wallet = app(WalletService::class)->forUser($this->customer->id);
        app(WalletService::class)->credit($wallet->wallet_id, 1_000_000, WalletTransaction::TYPE_TOP_UP, 'Seed');
    }

    public function test_full_refund_returns_the_money_to_the_wallet(): void
    {
        $order = $this->makePaidOrder();
        $this->assertSame(500_000.0, (float) $this->balance());

        $result = app(RefundService::class)->refund($order, 500_000, 'Damaged item', $this->admin);

        $this->assertSame('refunded', $result['status']);
        $this->assertSame(1_000_000.0, (float) $this->balance());
        $this->assertSame(PaymentStatus::REFUNDED, $order->fresh()->payment_status);

        $refund = Transaction::where('order_id', $order->order_id)->where('type', 'refund')->firstOrFail();
        $this->assertSame('wallet', $refund->gateway);
        $this->assertSame('completed', $refund->status);
        $this->assertSame(500_000.0, (float) $refund->amount);
    }

    public function test_partial_refunds_credit_the_exact_total_back(): void
    {
        $order = $this->makePaidOrder();
        $service = app(RefundService::class);

        $service->refund($order, 200_000, 'First part', $this->admin);
        $this->assertSame(700_000.0, (float) $this->balance());
        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);

        $service->refund($order->fresh(), 300_000, 'Remaining', $this->admin);
        $this->assertSame(1_000_000.0, (float) $this->balance());
        $this->assertSame(PaymentStatus::REFUNDED, $order->fresh()->payment_status);

        $this->assertEqualsWithDelta(
            500_000,
            (float) Transaction::where('order_id', $order->order_id)->where('type', 'refund')->sum('amount'),
            0.01
        );
    }

    public function test_customer_cancelling_a_wallet_order_refunds_immediately(): void
    {
        $order = $this->makePaidOrder();
        $this->assertSame(500_000.0, (float) $this->balance());

        $this->actingAs($this->customer)
            ->post(route('user.orders.cancel', $order), ['reason' => 'Changed my mind'])
            ->assertRedirect();

        $fresh = $order->fresh();
        $this->assertSame(OrderStatus::CANCELLED, $fresh->status);
        $this->assertSame(PaymentStatus::REFUNDED, $fresh->payment_status);
        $this->assertSame(1_000_000.0, (float) $this->balance());

        $this->assertDatabaseHas('transactions', [
            'order_id' => $order->order_id,
            'type' => 'refund',
            'gateway' => 'wallet',
            'status' => 'completed',
            'amount' => 500_000,
        ]);
    }

    public function test_refund_stays_manual_when_the_wallet_is_locked(): void
    {
        $order = $this->makePaidOrder();

        Wallet::where('user_id', $this->customer->id)->update(['status' => 'suspended']);

        $result = app(RefundService::class)->refund($order, 500_000, 'Damaged item', $this->admin);

        $this->assertSame('manual_required', $result['status']);
        $this->assertSame(500_000.0, (float) $this->balance());
        $this->assertSame(0, Transaction::where('order_id', $order->order_id)->where('type', 'refund')->count());
    }

    private function makePaidOrder(): Order
    {
        $product = Product::factory()->create([
            'status' => ProductStatus::PUBLISHED->value,
            'is_active' => true,
        ]);

        $variant = ProductVariant::factory()->for($product, 'product')->create([
            'price' => 500_000,
            'stock_quantity' => 5,
        ]);

        $variant->forceFill(['reserved_quantity' => 0, 'track_inventory' => true])->save();

        $order = Order::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => OrderStatus::PENDING_CONFIRMATION->value,
            'payment_status' => PaymentStatus::UNPAID->value,
            'payment_method' => 4,
            'sub_total' => 500_000,
            'shipping_fee' => 0,
            'discount_amount' => 0,
            'total_amount' => 500_000,
            'currency' => 'VND',
            'exchange_rate' => 1,
            'total_amount_base' => 500_000,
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

        app(WalletPaymentService::class)->pay($order, $this->customer);

        return $order->fresh();
    }

    private function balance(): float
    {
        return (float) Wallet::where('user_id', $this->customer->id)->value('balance');
    }
}
