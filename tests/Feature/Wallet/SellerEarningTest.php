<?php

namespace Tests\Feature\Wallet;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\SellerEarning;
use App\Models\Shop;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\SellerEarningService;
use App\Services\WalletService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellerEarningTest extends TestCase
{
    use RefreshDatabase;

    private SellerEarningService $earningService;

    private WalletService $walletService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->earningService = app(SellerEarningService::class);
        $this->walletService = app(WalletService::class);
    }

    public function test_delivered_paid_order_credits_seller_wallet_with_commission(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([$this->line($seller, 1_000_000)], OrderStatus::DELIVERED, PaymentStatus::PAID);

        $this->earningService->recordForOrder($order);

        $earning = SellerEarning::where('order_id', $order->order_id)->firstOrFail();

        $this->assertSame(1_000_000.0, (float) $earning->gross_amount);
        $this->assertSame(100_000.0, (float) $earning->commission_amount);
        $this->assertSame(900_000.0, (float) $earning->net_amount);
        $this->assertSame(SellerEarning::STATUS_AVAILABLE, $earning->status);

        $wallet = $this->walletService->forUser($seller->id);
        $this->assertSame(900_000.0, (float) $wallet->balance);

        $transaction = WalletTransaction::where('wallet_id', $wallet->wallet_id)
            ->where('type', WalletTransaction::TYPE_EARNING)
            ->firstOrFail();

        $this->assertSame(900_000.0, (float) $transaction->amount);
        $this->assertSame('seller_earning', $transaction->reference_type);
    }

    public function test_duplicate_events_only_credit_once(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([$this->line($seller, 1_000_000)], OrderStatus::DELIVERED, PaymentStatus::PAID);

        $this->earningService->recordForOrder($order);
        $this->earningService->recordForOrder($order);
        $this->earningService->recordForOrder($order);

        $wallet = $this->walletService->forUser($seller->id);

        $this->assertSame(900_000.0, (float) $wallet->balance);
        $this->assertSame(1, SellerEarning::where('order_id', $order->order_id)->count());
        $this->assertSame(
            1,
            WalletTransaction::where('wallet_id', $wallet->wallet_id)
                ->where('type', WalletTransaction::TYPE_EARNING)
                ->count()
        );
    }

    public function test_multi_seller_order_splits_earnings_per_seller(): void
    {
        [$sellerA] = $this->makeSeller(10.0);
        [$sellerB] = $this->makeSeller(8.5);

        $order = $this->makeOrder(
            [
                $this->line($sellerA, 600_000),
                $this->line($sellerB, 400_000),
            ],
            OrderStatus::DELIVERED,
            PaymentStatus::PAID,
        );

        $this->earningService->recordForOrder($order);

        $earningA = SellerEarning::where('order_id', $order->order_id)->where('seller_id', $sellerA->id)->firstOrFail();
        $earningB = SellerEarning::where('order_id', $order->order_id)->where('seller_id', $sellerB->id)->firstOrFail();

        $this->assertSame(540_000.0, (float) $earningA->net_amount);
        $this->assertSame(366_000.0, (float) $earningB->net_amount);
        $this->assertSame(540_000.0, (float) $this->walletService->forUser($sellerA->id)->balance);
        $this->assertSame(366_000.0, (float) $this->walletService->forUser($sellerB->id)->balance);
    }

    public function test_discount_share_is_deducted_before_commission(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder(
            [$this->line($seller, 1_000_000, discountShare: 200_000)],
            OrderStatus::DELIVERED,
            PaymentStatus::PAID,
        );

        $this->earningService->recordForOrder($order);

        $earning = SellerEarning::where('order_id', $order->order_id)->firstOrFail();

        $this->assertSame(200_000.0, (float) $earning->discount_amount);
        $this->assertSame(80_000.0, (float) $earning->commission_amount);
        $this->assertSame(720_000.0, (float) $earning->net_amount);
    }

    public function test_order_is_not_credited_before_delivery(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([$this->line($seller, 1_000_000)], OrderStatus::PROCESSING, PaymentStatus::PAID);

        $this->earningService->recordForOrder($order);

        $this->assertSame(0, SellerEarning::where('order_id', $order->order_id)->count());
    }

    public function test_cod_order_is_credited_only_when_payment_is_recorded(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([$this->line($seller, 1_000_000)], OrderStatus::DELIVERED, PaymentStatus::UNPAID);

        $this->earningService->recordForOrder($order);

        $this->assertSame(0, SellerEarning::where('order_id', $order->order_id)->count());

        $order->update(['payment_status' => PaymentStatus::PAID]);

        $this->assertSame(1, SellerEarning::where('order_id', $order->order_id)->count());
        $this->assertSame(900_000.0, (float) $this->walletService->forUser($seller->id)->balance);
    }

    public function test_delivering_order_through_the_observer_credits_the_seller(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([$this->line($seller, 500_000)], OrderStatus::DELIVERING, PaymentStatus::PAID);

        $order->update(['status' => OrderStatus::DELIVERED]);

        $this->assertSame(450_000.0, (float) $this->walletService->forUser($seller->id)->balance);
    }

    public function test_suspended_wallet_is_skipped(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([$this->line($seller, 1_000_000)], OrderStatus::DELIVERED, PaymentStatus::PAID);

        $this->walletService->forUser($seller->id)->update(['status' => 'suspended']);

        $this->earningService->recordForOrder($order);

        $this->assertSame(0, SellerEarning::where('order_id', $order->order_id)->count());
        $this->assertSame(0.0, (float) $this->walletService->forUser($seller->id)->balance);
    }

    public function test_full_commission_creates_a_zero_earning_row_without_crediting(): void
    {
        [$seller] = $this->makeSeller(100.0);
        $order = $this->makeOrder([$this->line($seller, 1_000_000)], OrderStatus::DELIVERED, PaymentStatus::PAID);

        $this->earningService->recordForOrder($order);

        $earning = SellerEarning::where('order_id', $order->order_id)->firstOrFail();

        $this->assertSame(0.0, (float) $earning->net_amount);
        $this->assertNull($earning->wallet_transaction_id);
        $this->assertSame(0.0, (float) $this->walletService->forUser($seller->id)->balance);
        $this->assertSame(
            0,
            WalletTransaction::where('type', WalletTransaction::TYPE_EARNING)->count()
        );
    }

    public function test_items_without_a_seller_are_ignored(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([$this->line($seller, 1_000_000)], OrderStatus::DELIVERED, PaymentStatus::PAID);

        $order->items()->update(['seller_id' => null]);

        $this->earningService->recordForOrder($order->fresh());

        $this->assertSame(0, SellerEarning::where('order_id', $order->order_id)->count());
        $this->assertSame(0.0, (float) $this->walletService->forUser($seller->id)->balance);
    }

    public function test_null_commission_rate_falls_back_to_the_marketplace_default(): void
    {
        config(['marketplace.default_commission_rate' => 12.5]);

        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([$this->line($seller, 1_000_000)], OrderStatus::DELIVERED, PaymentStatus::PAID);

        $order->items()->update(['commission_rate' => null]);

        $this->earningService->recordForOrder($order->fresh());

        $earning = SellerEarning::where('order_id', $order->order_id)->firstOrFail();

        $this->assertSame(12.5, (float) $earning->commission_rate);
        $this->assertSame(125_000.0, (float) $earning->commission_amount);
        $this->assertSame(875_000.0, (float) $earning->net_amount);
    }

    public function test_seller_earnings_table_rejects_duplicate_rows(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([$this->line($seller, 1_000_000)], OrderStatus::DELIVERED, PaymentStatus::PAID);

        $this->earningService->recordForOrder($order);

        $existing = SellerEarning::where('order_id', $order->order_id)->firstOrFail();

        $this->expectException(QueryException::class);

        SellerEarning::create([
            'order_id' => $order->order_id,
            'seller_id' => $seller->id,
            'wallet_id' => $existing->wallet_id,
            'gross_amount' => 1_000_000,
            'discount_amount' => 0,
            'commission_rate' => 10,
            'commission_amount' => 100_000,
            'net_amount' => 900_000,
            'reversed_amount' => 0,
            'status' => SellerEarning::STATUS_AVAILABLE,
        ]);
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

    /**
     * @return array{seller: User, amount: float, discount: float}
     */
    private function line(User $seller, float $amount, float $discountShare = 0): array
    {
        return ['seller' => $seller, 'amount' => $amount, 'discount' => $discountShare];
    }

    /**
     * @param  list<array{seller: User, amount: float, discount: float}>  $lines
     */
    private function makeOrder(array $lines, OrderStatus $status, PaymentStatus $paymentStatus): Order
    {
        $customer = User::factory()->create();
        $subtotal = array_sum(array_column($lines, 'amount'));
        $discount = array_sum(array_column($lines, 'discount'));

        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'status' => $status->value,
            'payment_status' => $paymentStatus->value,
            'payment_method' => 3,
            'sub_total' => $subtotal,
            'shipping_fee' => 0,
            'discount_amount' => $discount,
            'total_amount' => $subtotal - $discount,
            'currency' => 'VND',
            'exchange_rate' => 1,
            'total_amount_base' => $subtotal - $discount,
        ]);

        foreach ($lines as $line) {
            $seller = $line['seller'];
            $shop = Shop::where('owner_id', $seller->id)->firstOrFail();

            $product = Product::factory()->create([
                'seller_id' => $seller->id,
                'shop_id' => $shop->id,
                'status' => ProductStatus::PUBLISHED->value,
                'is_active' => true,
            ]);

            $variant = ProductVariant::factory()->for($product, 'product')->create([
                'price' => $line['amount'],
                'stock_quantity' => 10,
            ]);

            OrderItem::factory()->forOrder($order)->create([
                'seller_id' => $seller->id,
                'commission_rate' => $shop->commission_rate,
                'discount_share' => $line['discount'],
                'variant_id' => $variant->variant_id,
                'quantity' => 1,
                'unit_price' => $line['amount'],
                'total_price' => $line['amount'],
            ]);
        }

        return $order->fresh();
    }
}
