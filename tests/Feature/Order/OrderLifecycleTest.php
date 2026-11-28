<?php

namespace Tests\Feature\Order;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\Gateways\StripeGateway;
use App\Services\RefundService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        config([
            'shipping.providers.jnt.label' => 'J&T Express',
            'shipping.providers.other.label' => 'Khác',
            'shipping.providers.other.requires_name' => true,
        ]);
    }

    public function test_seller_can_advance_status_but_cannot_skip_steps(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PENDING_CONFIRMATION);

        $this->actingAs($seller)
            ->put(route('seller.orders.updateStatus', $order), ['status' => 'processing'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(OrderStatus::PROCESSING, $order->fresh()->status);
        $this->assertDatabaseHas('order_status_events', [
            'order_id' => $order->order_id,
            'from_status' => 'pending_confirmation',
            'to_status' => 'processing',
        ]);

        $this->actingAs($seller)
            ->put(route('seller.orders.updateStatus', $order), ['status' => 'delivered'])
            ->assertSessionHasErrors('status');

        $this->assertSame(OrderStatus::PROCESSING, $order->fresh()->status);
    }

    public function test_seller_order_page_exposes_transitions_and_shipping(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PROCESSING);

        $this->actingAs($seller)
            ->get(route('seller.orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Seller/Orders/Show')
                ->where('order.status', 'processing')
                ->where('allowedStatuses.0.value', 'pending_assignment')
                ->where('canHandover', true)
                ->where('shipping', null)
            );
    }

    public function test_admin_handover_creates_shipment_and_shipping_status_advances_the_order(): void
    {
        $admin = $this->makeUser('Admin');
        $customer = $this->makeUser('Customer');
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'status' => OrderStatus::PROCESSING->value,
            'shipping_fee' => 30000,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.orders.shipment', $order), [
                'shipping_provider' => 'jnt',
                'tracking_number' => 'JNT-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('shipping_details', [
            'order_id' => $order->order_id,
            'shipping_provider' => 'jnt',
            'tracking_number' => 'JNT-001',
            'status' => 'in_transit',
        ]);
        $this->assertSame(OrderStatus::ASSIGNED_TO_SHIPPER, $order->fresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.orders.shipment.update', $order), ['status' => 'out_for_delivery'])
            ->assertSessionHasNoErrors();

        $this->assertSame(OrderStatus::DELIVERING, $order->fresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.orders.shipment.update', $order), ['status' => 'delivered'])
            ->assertSessionHasNoErrors();

        $this->assertSame(OrderStatus::DELIVERED, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->delivered_at);
    }

    public function test_customer_confirms_a_delivered_order(): void
    {
        $customer = $this->makeUser('Customer');
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'status' => OrderStatus::DELIVERED->value,
            'payment_status' => PaymentStatus::PAID->value,
        ]);

        $this->actingAs($customer)
            ->post(route('user.orders.confirm-delivery', $order))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(OrderStatus::COMPLETED, $order->fresh()->status);
    }

    public function test_cod_order_cannot_be_completed_before_cash_is_recorded(): void
    {
        $customer = $this->makeUser('Customer');
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'status' => OrderStatus::DELIVERED->value,
            'payment_status' => PaymentStatus::UNPAID->value,
            'payment_method' => 1,
        ]);

        $this->actingAs($customer)
            ->post(route('user.orders.confirm-delivery', $order))
            ->assertSessionHasErrors('payment');

        $this->assertSame(OrderStatus::DELIVERED, $order->fresh()->status);

        $admin = $this->makeUser('Admin');

        $this->actingAs($admin)
            ->post(route('admin.orders.confirmCod', $order))
            ->assertSessionHasNoErrors();

        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);

        $this->actingAs($customer)
            ->post(route('user.orders.confirm-delivery', $order))
            ->assertSessionHasNoErrors();

        $this->assertSame(OrderStatus::COMPLETED, $order->fresh()->status);
    }

    public function test_customer_cannot_confirm_another_users_order(): void
    {
        $customer = $this->makeUser('Customer');
        $other = $this->makeUser('Customer');
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'status' => OrderStatus::DELIVERED->value,
            'payment_status' => PaymentStatus::PAID->value,
        ]);

        $this->actingAs($other)
            ->post(route('user.orders.confirm-delivery', $order))
            ->assertForbidden();
    }

    public function test_refund_uses_the_gateway_and_tracks_partial_amounts(): void
    {
        $admin = $this->makeUser('Admin');
        $order = $this->makePaidOrder('stripe', 'pi_test_123', 100);
        $this->bindStripeRefund('refunded', 're_test_1');

        $service = app(RefundService::class);

        $partial = $service->refund($order, 40, 'Damaged item', $admin);
        $this->assertSame('refunded', $partial['status']);
        $this->assertDatabaseHas('transactions', [
            'order_id' => $order->order_id,
            'type' => 'refund',
            'amount' => 40,
            'gateway' => 'stripe',
            'gateway_transaction_id' => 're_test_1-1',
        ]);
        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);

        $rest = $service->refund($order->fresh(), 60, 'Remaining', $admin);
        $this->assertSame('refunded', $rest['status']);
        $this->assertSame(PaymentStatus::REFUNDED, $order->fresh()->payment_status);

        $over = $service->refund($order->fresh(), 1, 'Too much', $admin);
        $this->assertSame('failed', $over['status']);
    }

    public function test_stripe_order_without_payment_intent_requires_manual_recording(): void
    {
        $admin = $this->makeUser('Admin');
        $order = $this->makePaidOrder('stripe', null, 100);
        $this->bindStripeRefund('manual_required', null);

        $service = app(RefundService::class);

        $blocked = $service->refund($order, 100, 'Old order', $admin);
        $this->assertSame('manual_required', $blocked['status']);
        $this->assertDatabaseMissing('transactions', ['order_id' => $order->order_id, 'type' => 'refund']);

        $manual = $service->refund($order, 100, 'Old order', $admin, true);
        $this->assertSame('manual', $manual['status']);
        $this->assertDatabaseHas('transactions', [
            'order_id' => $order->order_id,
            'type' => 'refund',
            'gateway' => 'manual',
        ]);
        $this->assertSame(PaymentStatus::REFUNDED, $order->fresh()->payment_status);
    }

    public function test_repeated_stripe_refund_id_is_recorded_once(): void
    {
        $admin = $this->makeUser('Admin');
        $order = $this->makePaidOrder('stripe', 'pi_same', 100);

        $this->app->instance(StripeGateway::class, new class implements PaymentGateway
        {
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
                return ['status' => 'refunded', 'refund_id' => 're_same', 'message' => 'fake'];
            }
        });

        $service = app(RefundService::class);
        $service->refund($order, 30, 'First', $admin);
        $service->refund($order->fresh(), 30, 'Retry', $admin);

        $this->assertSame(1, Transaction::where('order_id', $order->order_id)->where('type', 'refund')->count());
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('name->en', $role)->firstOrFail());

        return $user;
    }

    private function orderForSeller(User $seller, OrderStatus $status): Order
    {
        $product = Product::factory()->create(['seller_id' => $seller->id]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->product_id]);
        $order = Order::factory()->create(['status' => $status->value]);
        OrderItem::factory()->create([
            'order_id' => $order->order_id,
            'variant_id' => $variant->variant_id,
        ]);

        return $order;
    }

    private function makePaidOrder(string $gateway, ?string $gatewayTransactionId, float $amount): Order
    {
        $order = Order::factory()->create([
            'payment_status' => PaymentStatus::PAID->value,
            'currency' => 'VND',
        ]);

        Transaction::create([
            'order_id' => $order->order_id,
            'type' => 'payment',
            'amount' => $amount,
            'currency' => 'VND',
            'gateway' => $gateway,
            'gateway_transaction_id' => $gatewayTransactionId,
            'status' => 'completed',
        ]);

        return $order;
    }

    private function bindStripeRefund(string $status, ?string $refundId): void
    {
        $this->app->instance(StripeGateway::class, new class($status, $refundId) implements PaymentGateway
        {
            private int $calls = 0;

            public function __construct(private string $status, private ?string $refundId) {}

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
                $id = $this->refundId ? $this->refundId.'-'.$this->calls : null;

                return ['status' => $this->status, 'refund_id' => $id, 'message' => 'fake'];
            }
        });
    }
}
