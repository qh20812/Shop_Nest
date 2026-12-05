<?php

namespace Tests\Feature\Wallet;

use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Notifications\SellerEarningNotification;
use App\Notifications\WalletWithdrawalNotification;
use App\Services\SellerEarningService;
use App\Services\WalletService;
use App\Services\WalletWithdrawalService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WalletNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $admin;

    private WalletWithdrawalService $withdrawalService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->seller = User::factory()->create();
        $this->seller->roles()->attach(Role::where('name->en', 'Seller')->first());

        $this->admin = User::factory()->create();
        $this->admin->roles()->attach(Role::where('name->en', 'Admin')->first());

        $wallet = app(WalletService::class)->forUser($this->seller->id);
        app(WalletService::class)->credit($wallet->wallet_id, 500_000, WalletTransaction::TYPE_ADJUSTMENT, 'Seed');

        $this->withdrawalService = app(WalletWithdrawalService::class);
    }

    public function test_requesting_a_withdrawal_notifies_admins(): void
    {
        Notification::fake();

        $this->actingAs($this->seller)->postJson(route('wallet.withdrawals.store'), [
            'amount' => 200_000,
            'bank_name' => 'Vietcombank',
            'account_number' => '0123456789',
            'account_name' => 'NGUYEN VAN A',
        ])->assertCreated();

        Notification::assertSentTo($this->admin, WalletWithdrawalNotification::class);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->admin->id,
            'type' => NotificationType::ADMIN_WALLET_WITHDRAWAL->value,
            'action_url' => '/admin/wallet-withdrawals',
        ]);
    }

    public function test_paying_a_withdrawal_notifies_the_seller(): void
    {
        Notification::fake();

        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());
        $this->withdrawalService->markPaid($this->admin, $withdrawal);

        Notification::assertSentTo($this->seller, WalletWithdrawalNotification::class);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->seller->id,
            'type' => NotificationType::WALLET_WITHDRAWAL_PAID->value,
            'action_url' => '/wallet',
        ]);
    }

    public function test_rejecting_a_withdrawal_notifies_the_seller(): void
    {
        Notification::fake();

        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());
        $this->withdrawalService->reject($this->admin, $withdrawal, 'Account name mismatch');

        Notification::assertSentTo($this->seller, WalletWithdrawalNotification::class);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->seller->id,
            'type' => NotificationType::WALLET_WITHDRAWAL_REJECTED->value,
            'action_url' => '/wallet',
        ]);
    }

    public function test_crediting_an_earning_notifies_the_seller(): void
    {
        Notification::fake();

        $order = $this->makeDeliveredPaidOrder();
        app(SellerEarningService::class)->recordForOrder($order);

        Notification::assertSentTo($this->seller, SellerEarningNotification::class);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->seller->id,
            'type' => NotificationType::SELLER_PAYMENT_RECEIVED->value,
        ]);
    }

    private function makeDeliveredPaidOrder(): Order
    {
        $shop = Shop::factory()->active()->create([
            'owner_id' => $this->seller->id,
            'commission_rate' => 10,
        ]);

        $product = Product::factory()->create([
            'seller_id' => $this->seller->id,
            'shop_id' => $shop->id,
            'status' => ProductStatus::PUBLISHED->value,
            'is_active' => true,
        ]);

        $variant = ProductVariant::factory()->for($product, 'product')->create([
            'price' => 1_000_000,
            'stock_quantity' => 5,
        ]);

        $order = Order::factory()->create([
            'customer_id' => User::factory()->create()->id,
            'status' => OrderStatus::DELIVERED->value,
            'payment_status' => PaymentStatus::PAID->value,
            'payment_method' => 3,
            'sub_total' => 1_000_000,
            'shipping_fee' => 0,
            'discount_amount' => 0,
            'total_amount' => 1_000_000,
            'currency' => 'VND',
            'exchange_rate' => 1,
            'total_amount_base' => 1_000_000,
        ]);

        OrderItem::factory()->forOrder($order)->create([
            'seller_id' => $this->seller->id,
            'commission_rate' => 10,
            'discount_share' => 0,
            'variant_id' => $variant->variant_id,
            'quantity' => 1,
            'unit_price' => 1_000_000,
            'total_price' => 1_000_000,
        ]);

        return $order->fresh();
    }

    /**
     * @return array{bank_name: string, account_number: string, account_name: string}
     */
    private function bankDetails(): array
    {
        return [
            'bank_name' => 'Vietcombank',
            'account_number' => '0123456789',
            'account_name' => 'NGUYEN VAN A',
        ];
    }
}
