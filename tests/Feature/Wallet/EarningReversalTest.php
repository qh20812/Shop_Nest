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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EarningReversalTest extends TestCase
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

    public function test_returned_order_reverses_the_earning(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([['seller' => $seller, 'amount' => 1_000_000]], OrderStatus::DELIVERED, PaymentStatus::PAID);

        $this->earningService->recordForOrder($order);
        $order->update(['status' => OrderStatus::RETURNED]);

        $earning = SellerEarning::where('order_id', $order->order_id)->firstOrFail();

        $this->assertSame(SellerEarning::STATUS_REVERSED, $earning->status);
        $this->assertSame(900_000.0, (float) $earning->reversed_amount);
        $this->assertSame(0.0, (float) $this->walletService->forUser($seller->id)->balance);

        $reversal = WalletTransaction::where('type', WalletTransaction::TYPE_EARNING_REVERSAL)->firstOrFail();
        $this->assertSame(900_000.0, (float) $reversal->amount);
        $this->assertSame('debit', $reversal->direction);
    }

    public function test_refunded_payment_reverses_the_earning(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([['seller' => $seller, 'amount' => 1_000_000]], OrderStatus::DELIVERED, PaymentStatus::PAID);

        $this->earningService->recordForOrder($order);
        $order->update(['payment_status' => PaymentStatus::REFUNDED]);

        $this->assertSame(
            SellerEarning::STATUS_REVERSED,
            SellerEarning::where('order_id', $order->order_id)->firstOrFail()->status
        );
        $this->assertSame(0.0, (float) $this->walletService->forUser($seller->id)->balance);
    }

    public function test_partial_reversal_is_shared_between_sellers_proportionally(): void
    {
        [$sellerA] = $this->makeSeller(10.0);
        [$sellerB] = $this->makeSeller(8.5);

        $order = $this->makeOrder(
            [
                ['seller' => $sellerA, 'amount' => 600_000],
                ['seller' => $sellerB, 'amount' => 400_000],
            ],
            OrderStatus::DELIVERED,
            PaymentStatus::PAID,
        );

        $this->earningService->recordForOrder($order);
        $this->earningService->reverseForOrder($order, 100_000, 'partial_refund');

        $earningA = SellerEarning::where('order_id', $order->order_id)->where('seller_id', $sellerA->id)->firstOrFail();
        $earningB = SellerEarning::where('order_id', $order->order_id)->where('seller_id', $sellerB->id)->firstOrFail();

        $this->assertEqualsWithDelta(
            100_000,
            (float) $earningA->reversed_amount + (float) $earningB->reversed_amount,
            0.01
        );
        $this->assertEqualsWithDelta(59602.65, (float) $earningA->reversed_amount, 0.01);
        $this->assertEqualsWithDelta(40397.35, (float) $earningB->reversed_amount, 0.01);
        $this->assertSame(SellerEarning::STATUS_AVAILABLE, $earningA->status);
    }

    public function test_reversal_can_push_the_wallet_negative_when_the_seller_already_withdrew(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([['seller' => $seller, 'amount' => 1_000_000]], OrderStatus::DELIVERED, PaymentStatus::PAID);

        $this->earningService->recordForOrder($order);

        $wallet = $this->walletService->forUser($seller->id);
        $this->walletService->debit($wallet->wallet_id, 900_000, WalletTransaction::TYPE_WITHDRAWAL, 'simulated payout');

        $order->update(['status' => OrderStatus::RETURNED]);

        $this->assertSame(-900_000.0, (float) $this->walletService->forUser($seller->id)->balance);
    }

    public function test_reversing_twice_does_not_double_charge(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([['seller' => $seller, 'amount' => 1_000_000]], OrderStatus::DELIVERED, PaymentStatus::PAID);

        $this->earningService->recordForOrder($order);
        $this->earningService->reverseForOrder($order);
        $this->earningService->reverseForOrder($order);

        $this->assertSame(0.0, (float) $this->walletService->forUser($seller->id)->balance);
    }

    public function test_reversal_amount_is_capped_at_the_outstanding_earning(): void
    {
        [$seller] = $this->makeSeller(10.0);
        $order = $this->makeOrder([['seller' => $seller, 'amount' => 1_000_000]], OrderStatus::DELIVERED, PaymentStatus::PAID);

        $this->earningService->recordForOrder($order);
        $this->earningService->reverseForOrder($order, 5_000_000, 'over_refund');

        $earning = SellerEarning::where('order_id', $order->order_id)->firstOrFail();

        $this->assertEqualsWithDelta(900_000, (float) $earning->reversed_amount, 0.01);
        $this->assertSame(SellerEarning::STATUS_REVERSED, $earning->status);
        $this->assertSame(0.0, (float) $this->walletService->forUser($seller->id)->balance);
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
     * @param  list<array{seller: User, amount: float}>  $lines
     */
    private function makeOrder(array $lines, OrderStatus $status, PaymentStatus $paymentStatus): Order
    {
        $customer = User::factory()->create();
        $subtotal = array_sum(array_column($lines, 'amount'));

        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'status' => $status->value,
            'payment_status' => $paymentStatus->value,
            'payment_method' => 3,
            'sub_total' => $subtotal,
            'shipping_fee' => 0,
            'discount_amount' => 0,
            'total_amount' => $subtotal,
            'currency' => 'VND',
            'exchange_rate' => 1,
            'total_amount_base' => $subtotal,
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
                'discount_share' => 0,
                'variant_id' => $variant->variant_id,
                'quantity' => 1,
                'unit_price' => $line['amount'],
                'total_price' => $line['amount'],
            ]);
        }

        return $order->fresh();
    }
}
