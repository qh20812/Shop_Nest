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
use App\Models\Transaction;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\Gateways\StripeGateway;
use App\Services\RefundService;
use App\Services\SellerEarningService;
use App\Services\WalletService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefundEarningIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private SellerEarningService $earningService;

    private WalletService $walletService;

    private User $seller;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->earningService = app(SellerEarningService::class);
        $this->walletService = app(WalletService::class);

        $this->seller = User::factory()->create();
        $this->seller->roles()->attach(Role::where('name->en', 'Seller')->first());

        $this->admin = User::factory()->create();
        $this->admin->roles()->attach(Role::where('name->en', 'Admin')->first());
    }

    public function test_partial_stripe_refund_reverses_the_same_share_of_the_seller_net(): void
    {
        $order = $this->makeOrder(gateway: 'stripe');
        $this->earningService->recordForOrder($order);

        $this->bindStripeRefund();
        $result = app(RefundService::class)->refund($order->fresh(), 400_000, 'Damaged item', $this->admin);

        $this->assertSame('refunded', $result['status']);

        $earning = SellerEarning::where('order_id', $order->order_id)->firstOrFail();
        $this->assertEqualsWithDelta(360_000, (float) $earning->reversed_amount, 0.01);
        $this->assertSame(SellerEarning::STATUS_AVAILABLE, $earning->status);
        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
        $this->assertEqualsWithDelta(540_000, (float) $this->walletService->forUser($this->seller->id)->balance, 0.01);
    }

    public function test_two_partial_refunds_together_reverse_the_whole_earning_once(): void
    {
        $order = $this->makeOrder(gateway: 'stripe');
        $this->earningService->recordForOrder($order);

        $this->bindStripeRefund();
        $service = app(RefundService::class);

        $service->refund($order->fresh(), 400_000, 'First', $this->admin);
        $service->refund($order->fresh(), 600_000, 'Remaining', $this->admin);

        $earning = SellerEarning::where('order_id', $order->order_id)->firstOrFail();

        $this->assertSame(PaymentStatus::REFUNDED, $order->fresh()->payment_status);
        $this->assertSame(SellerEarning::STATUS_REVERSED, $earning->status);
        $this->assertEqualsWithDelta(900_000, (float) $earning->reversed_amount, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->walletService->forUser($this->seller->id)->balance, 0.01);

        $reversedTotal = (float) WalletTransaction::query()
            ->where('type', WalletTransaction::TYPE_EARNING_REVERSAL)
            ->sum('amount');

        $this->assertEqualsWithDelta(900_000, $reversedTotal, 0.01);
    }

    public function test_manual_cod_refund_reverses_only_the_refunded_share(): void
    {
        $order = $this->makeOrder(gateway: 'cod');
        $this->earningService->recordForOrder($order);

        $result = app(RefundService::class)->refund($order->fresh(), 250_000, 'Partial return', $this->admin, true);

        $this->assertSame('manual', $result['status']);

        $earning = SellerEarning::where('order_id', $order->order_id)->firstOrFail();
        $this->assertEqualsWithDelta(225_000, (float) $earning->reversed_amount, 0.01);
        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
        $this->assertEqualsWithDelta(675_000, (float) $this->walletService->forUser($this->seller->id)->balance, 0.01);
    }

    public function test_refund_before_delivery_leaves_no_earning_to_reverse(): void
    {
        $order = $this->makeOrder(gateway: 'stripe', status: OrderStatus::PROCESSING);
        $this->earningService->recordForOrder($order);

        $this->bindStripeRefund();
        app(RefundService::class)->refund($order->fresh(), 400_000, 'Damaged item', $this->admin);

        $this->assertSame(0, SellerEarning::where('order_id', $order->order_id)->count());
        $this->assertEqualsWithDelta(0, (float) $this->walletService->forUser($this->seller->id)->balance, 0.01);
    }

    private function makeOrder(string $gateway, OrderStatus $status = OrderStatus::DELIVERED): Order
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
            'stock_quantity' => 10,
        ]);

        $order = Order::factory()->create([
            'customer_id' => User::factory()->create()->id,
            'status' => $status->value,
            'payment_status' => PaymentStatus::PAID->value,
            'payment_method' => $gateway === 'cod' ? 1 : 3,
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

        Transaction::create([
            'order_id' => $order->order_id,
            'type' => 'payment',
            'amount' => 1_000_000,
            'currency' => 'VND',
            'gateway' => $gateway,
            'gateway_transaction_id' => $gateway === 'stripe' ? 'pi_test_earning' : null,
            'status' => 'completed',
        ]);

        return $order->fresh();
    }

    private function bindStripeRefund(): void
    {
        $this->app->instance(StripeGateway::class, new class implements PaymentGateway
        {
            private int $calls = 0;

            public function createPayment(Order $order): string
            {
                return '';
            }

            public function handleReturn(array $payload): array
            {
                return [];
            }

            public function handleWebhook(array $payload, ?string $signature = null): array
            {
                return [];
            }

            public function refund(Order $order, float $amount, string $reason): array
            {
                $this->calls++;

                return [
                    'status' => 'refunded',
                    'refund_id' => 're_earning_'.$this->calls,
                    'message' => 'fake',
                ];
            }
        });
    }
}
