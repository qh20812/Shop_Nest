<?php

namespace Tests\Feature\Checkout;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserAddress;
use App\Models\WalletTransaction;
use App\Services\WalletPaymentService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WalletCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private UserAddress $address;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->address = UserAddress::factory()->for($this->user)->create(['is_default' => true]);

        $product = Product::factory()->create([
            'status' => ProductStatus::PUBLISHED->value,
            'is_active' => true,
        ]);

        $this->variant = ProductVariant::factory()->for($product, 'product')->create([
            'price' => 250_000,
            'discount_price' => null,
            'stock_quantity' => 10,
        ]);

        $this->variant->forceFill(['reserved_quantity' => 0, 'track_inventory' => true])->save();
    }

    public function test_checkout_page_exposes_the_wallet_balance_and_method(): void
    {
        $this->addToCart();
        $this->creditWallet(1_000_000);

        $this->actingAs($this->user)
            ->get(route('checkout.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Checkout')
                ->where('wallet.balance', 1_000_000)
                ->where('wallet.status', 'active')
                ->where('paymentMethods', fn ($methods) => collect($methods)->pluck('id')->contains('wallet'))
            );
    }

    public function test_paying_with_the_wallet_marks_the_order_paid_and_clears_the_cart(): void
    {
        $this->addToCart();
        $this->creditWallet(1_000_000);

        $response = $this->actingAs($this->user)->postJson(route('checkout.store'), [
            'provider' => 'wallet',
            'address_id' => $this->address->id,
        ]);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertNotEmpty($response->json('redirect_url'));

        $order = Order::where('customer_id', $this->user->id)->firstOrFail();

        $this->assertSame(PaymentStatus::PAID, $order->payment_status);
        $this->assertSame(OrderStatus::PROCESSING, $order->status);
        $this->assertSame(4, (int) $order->payment_method);
        $this->assertSame(530_000.0, (float) $order->total_amount);

        $this->assertSame(470_000.0, (float) app(WalletService::class)->forUser($this->user->id)->balance);

        $payment = Transaction::where('order_id', $order->order_id)->where('type', 'payment')->firstOrFail();
        $this->assertSame('wallet', $payment->gateway);
        $this->assertSame('completed', $payment->status);
        $this->assertSame(530_000.0, (float) $payment->amount);

        $this->assertSame(0, CartItem::where('user_id', $this->user->id)->count());
        $this->assertNotNull($order->fresh()->inventory_committed_at);
        $this->assertSame(8, (int) $this->variant->fresh()->stock_quantity);
    }

    public function test_wallet_payment_is_rejected_when_the_balance_is_too_low(): void
    {
        $this->addToCart();
        $this->creditWallet(100_000);

        $response = $this->actingAs($this->user)->postJson(route('checkout.store'), [
            'provider' => 'wallet',
            'address_id' => $this->address->id,
        ]);

        $response->assertStatus(422)->assertJson(['success' => false]);

        $order = Order::where('customer_id', $this->user->id)->firstOrFail();
        $this->assertSame(OrderStatus::CANCELLED, $order->status);
        $this->assertSame(PaymentStatus::FAILED, $order->payment_status);
        $this->assertSame(100_000.0, (float) app(WalletService::class)->forUser($this->user->id)->balance);
        $this->assertSame(0, Transaction::where('order_id', $order->order_id)->where('type', 'payment')->count());
        $this->assertSame(1, CartItem::where('user_id', $this->user->id)->count());
        $this->assertSame(0, (int) $this->variant->fresh()->reserved_quantity);
        $this->assertSame(10, (int) $this->variant->fresh()->stock_quantity);
    }

    public function test_locked_wallet_cannot_pay(): void
    {
        $this->addToCart();
        $this->creditWallet(1_000_000);
        app(WalletService::class)->forUser($this->user->id)->update(['status' => 'suspended']);

        $response = $this->actingAs($this->user)->postJson(route('checkout.store'), [
            'provider' => 'wallet',
            'address_id' => $this->address->id,
        ]);

        $response->assertStatus(422)->assertJson(['success' => false]);
        $this->assertSame(
            1_000_000.0,
            (float) app(WalletService::class)->forUser($this->user->id)->balance
        );
    }

    public function test_buy_now_can_be_paid_with_the_wallet(): void
    {
        $this->creditWallet(1_000_000);

        $buyNow = $this->actingAs($this->user)->postJson(route('product.buy.now', [
            'productId' => $this->variant->product_id,
        ]), [
            'variant_id' => $this->variant->variant_id,
            'quantity' => 2,
        ]);

        $buyNow->assertOk();
        $orderId = (int) $buyNow->json('order_id');

        $response = $this->actingAs($this->user)->postJson(route('buy.now.checkout', ['orderId' => $orderId]), [
            'provider' => 'wallet',
            'address_id' => $this->address->id,
        ]);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertNotEmpty($response->json('redirect_url'));

        $order = Order::findOrFail($orderId);
        $this->assertSame(PaymentStatus::PAID, $order->payment_status);
        $this->assertSame(4, (int) $order->payment_method);
        $this->assertNotNull($order->inventory_committed_at);
        $this->assertLessThan(1_000_000, (float) app(WalletService::class)->forUser($this->user->id)->balance);
    }

    public function test_paying_the_same_order_twice_only_charges_once(): void
    {
        $this->creditWallet(1_000_000);

        $buyNow = $this->actingAs($this->user)->postJson(route('product.buy.now', [
            'productId' => $this->variant->product_id,
        ]), [
            'variant_id' => $this->variant->variant_id,
            'quantity' => 1,
        ]);

        $order = Order::findOrFail((int) $buyNow->json('order_id'));
        $service = app(WalletPaymentService::class);

        $service->pay($order, $this->user);
        $service->pay($order->fresh(), $this->user);

        $this->assertSame(
            1,
            Transaction::where('order_id', $order->order_id)->where('type', 'payment')->count()
        );
        $this->assertSame(
            1,
            WalletTransaction::where('type', WalletTransaction::TYPE_PURCHASE)->count()
        );
    }

    private function addToCart(): void
    {
        CartItem::factory()
            ->for($this->user)
            ->for($this->variant, 'variant')
            ->create(['quantity' => 2]);
    }

    private function creditWallet(float $amount): void
    {
        $wallet = app(WalletService::class)->forUser($this->user->id);
        app(WalletService::class)->credit($wallet->wallet_id, $amount, WalletTransaction::TYPE_TOP_UP, 'Test balance');
    }
}
