<?php

namespace Tests\Browser;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserAddress;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Database\Seeders\RoleSeeder;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class WalletCheckoutUiTest extends DuskTestCase
{
    private User $customer;

    private UserAddress $address;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->customer = User::factory()->create([
            'email' => 'wallet.checkout.'.uniqid().'@example.test',
        ]);
        $this->customer->roles()->attach(Role::where('name->en', 'Customer')->firstOrFail());

        $this->address = UserAddress::factory()->for($this->customer)->create(['is_default' => true]);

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

        CartItem::factory()
            ->for($this->customer)
            ->for($this->variant, 'variant')
            ->create(['quantity' => 2]);

        $wallet = app(WalletService::class)->forUser($this->customer->id);
        app(WalletService::class)->credit(
            $wallet->wallet_id,
            2_000_000,
            WalletTransaction::TYPE_TOP_UP,
            'Dusk seed balance',
        );
    }

    protected function tearDown(): void
    {
        CartItem::where('user_id', $this->customer->id)->delete();

        $orderIds = Order::where('customer_id', $this->customer->id)->pluck('order_id');
        Transaction::whereIn('order_id', $orderIds)->delete();
        Order::whereIn('order_id', $orderIds)->delete();

        $walletIds = Wallet::where('user_id', $this->customer->id)->pluck('wallet_id');
        WalletTransaction::whereIn('wallet_id', $walletIds)->delete();
        Wallet::where('user_id', $this->customer->id)->delete();

        $this->address->forceDelete();
        $this->customer->roles()->detach();
        $this->customer->forceDelete();
        $this->variant->product->forceDelete();
        $this->variant->forceDelete();

        parent::tearDown();
    }

    public function test_customer_pays_with_the_wallet_from_checkout(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->customer->id)
                ->visit('/checkout')
                ->assertSee('Ví ShopNest')
                ->assertSee('Thanh toán bằng số dư ví ShopNest')
                ->radio('payment_method', 'wallet')
                ->press('Đặt hàng')
                ->waitUntil("window.location.href.indexOf('/user/orders/') !== -1", 20);
        });

        $order = Order::where('customer_id', $this->customer->id)->latest('order_id')->firstOrFail();

        $this->assertSame(PaymentStatus::PAID, $order->payment_status);
        $this->assertSame(OrderStatus::PROCESSING, $order->status);
        $this->assertSame(4, (int) $order->payment_method);
        $this->assertSame(
            1_470_000.0,
            (float) Wallet::where('user_id', $this->customer->id)->value('balance')
        );
    }
}
