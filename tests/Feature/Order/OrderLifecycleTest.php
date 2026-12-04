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
use App\Models\UserAddress;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\Gateways\StripeGateway;
use App\Services\RefundService;
use App\Services\ShipmentService;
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
                ->where('allowedStatuses.0.value', 'cancelled')
                ->where('canHandover', true)
                ->where('shipping', null)
            );
    }

    public function test_pending_order_only_offers_confirm_and_cancel(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PENDING_CONFIRMATION);

        $this->actingAs($seller)
            ->get(route('seller.orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('allowedStatuses', fn ($statuses) => collect($statuses)->pluck('value')->all() === ['processing', 'cancelled'])
            );
    }

    public function test_seller_cannot_set_internal_shipping_states(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PENDING_CONFIRMATION);

        foreach (['pending_assignment', 'assigned_to_shipper', 'delivering', 'delivered'] as $status) {
            $this->actingAs($seller)
                ->put(route('seller.orders.updateStatus', $order), ['status' => $status])
                ->assertSessionHasErrors('status');

            $this->assertSame(OrderStatus::PENDING_CONFIRMATION, $order->fresh()->status);
        }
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
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('success');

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

    public function test_seller_order_page_exposes_shipping_address(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PROCESSING);

        $this->addressFor($order);

        $this->actingAs($seller)
            ->get(route('seller.orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Seller/Orders/Show')
                ->where('shipping_address.full_address', '123 Lê Lợi')
                ->where('shipping_address.name', 'Nguyễn Văn A')
                ->where('shipping_address.phone', '0901234567')
            );
    }

    public function test_seller_still_sees_address_after_customer_deletes_it(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PROCESSING);
        $address = $this->addressFor($order);

        $address->delete();

        $this->actingAs($seller)
            ->get(route('seller.orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('shipping_address.full_address', '123 Lê Lợi')
            );
    }

    public function test_admin_order_page_exposes_shipping_address(): void
    {
        $admin = $this->makeUser('Admin');
        $order = Order::factory()->create(['status' => OrderStatus::PROCESSING->value]);

        $this->addressFor($order);

        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Orders/Show')
                ->where('shipping_address.full_address', '123 Lê Lợi')
                ->where('shipping_address.name', 'Nguyễn Văn A')
            );
    }

    public function test_seller_can_correct_tracking_number(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PROCESSING);

        $this->actingAs($seller)
            ->post(route('seller.orders.shipment', $order), [
                'shipping_provider' => 'jnt',
                'tracking_number' => 'JNT-001',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($seller)
            ->patch(route('seller.orders.shipment.tracking', $order), [
                'shipping_provider' => 'ghn',
                'tracking_number' => 'GHN-999',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('shipping_details', [
            'order_id' => $order->order_id,
            'shipping_provider' => 'ghn',
            'tracking_number' => 'GHN-999',
        ]);

        $history = $order->fresh()->shippingDetail->status_history;
        $this->assertStringContainsString('Cập nhật mã vận đơn', (string) json_encode($history, JSON_UNESCAPED_UNICODE));
    }

    public function test_tracking_cannot_be_changed_after_delivery(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PROCESSING);

        $this->actingAs($seller)->post(route('seller.orders.shipment', $order), [
            'shipping_provider' => 'jnt',
            'tracking_number' => 'JNT-001',
        ])->assertSessionHasNoErrors();

        $this->actingAs($seller)
            ->patch(route('seller.orders.shipment.update', $order), ['status' => 'delivered'])
            ->assertSessionHasNoErrors();

        $this->actingAs($seller)
            ->patch(route('seller.orders.shipment.tracking', $order), [
                'shipping_provider' => 'ghn',
                'tracking_number' => 'GHN-999',
            ])
            ->assertSessionHasErrors('tracking_number');

        $this->assertDatabaseHas('shipping_details', [
            'order_id' => $order->order_id,
            'tracking_number' => 'JNT-001',
        ]);
    }

    public function test_cancelling_shipment_cancels_the_order(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PROCESSING);

        $this->actingAs($seller)->post(route('seller.orders.shipment', $order), [
            'shipping_provider' => 'jnt',
            'tracking_number' => 'JNT-001',
        ])->assertSessionHasNoErrors();

        $this->actingAs($seller)
            ->patch(route('seller.orders.shipment.update', $order), ['status' => 'cancelled'])
            ->assertSessionHasNoErrors();

        $this->assertSame(OrderStatus::CANCELLED, $order->fresh()->status);
        $this->assertSame('cancelled', $order->fresh()->shippingDetail->status->value);
    }

    public function test_cancelling_the_order_cancels_the_shipment(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PROCESSING);

        $this->actingAs($seller)->post(route('seller.orders.shipment', $order), [
            'shipping_provider' => 'jnt',
            'tracking_number' => 'JNT-001',
        ])->assertSessionHasNoErrors();

        // Admin/automated cancellations no longer go through the seller page.
        $order->update(['status' => OrderStatus::CANCELLED->value]);

        $this->assertSame(OrderStatus::CANCELLED, $order->fresh()->status);
        $this->assertSame('cancelled', $order->fresh()->shippingDetail->status->value);
    }

    public function test_seller_cannot_cancel_after_handover(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PROCESSING);

        $this->actingAs($seller)->post(route('seller.orders.shipment', $order), [
            'shipping_provider' => 'jnt',
            'tracking_number' => 'JNT-001',
        ])->assertSessionHasNoErrors();

        $this->actingAs($seller)
            ->put(route('seller.orders.updateStatus', $order), ['status' => 'cancelled'])
            ->assertSessionHasErrors('status');

        $this->assertSame(OrderStatus::ASSIGNED_TO_SHIPPER, $order->fresh()->status);
        $this->assertSame('in_transit', $order->fresh()->shippingDetail->status->value);
    }

    public function test_cancel_reason_is_stored(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PROCESSING);

        $this->actingAs($seller)
            ->put(route('seller.orders.updateStatus', $order), ['status' => 'cancelled', 'note' => 'Hết hàng'])
            ->assertSessionHasNoErrors();

        $this->assertSame(OrderStatus::CANCELLED, $order->fresh()->status);
        $this->assertDatabaseHas('order_status_events', [
            'order_id' => $order->order_id,
            'to_status' => 'cancelled',
            'note' => 'Hết hàng',
        ]);
    }

    public function test_seller_cannot_mark_delivered_without_shipment(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::ASSIGNED_TO_SHIPPER);

        $this->actingAs($seller)
            ->put(route('seller.orders.updateStatus', $order), ['status' => 'delivered'])
            ->assertSessionHasErrors('status');

        $this->assertSame(OrderStatus::ASSIGNED_TO_SHIPPER, $order->fresh()->status);
    }

    public function test_no_manual_status_actions_after_handover(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PROCESSING);

        $this->actingAs($seller)->post(route('seller.orders.shipment', $order), [
            'shipping_provider' => 'jnt',
            'tracking_number' => 'JNT-001',
        ])->assertSessionHasNoErrors();

        $this->actingAs($seller)
            ->get(route('seller.orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('allowedStatuses', [])
            );
    }

    public function test_demo_tracking_numbers_do_not_get_a_tracking_url(): void
    {
        config(['shipping.providers.jnt.tracking_url' => 'https://carrier.test/{tracking}']);

        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PROCESSING);

        app(ShipmentService::class)->handover($order, 'jnt', null, 'DEMO-0001', $seller);

        $tracking = app(ShipmentService::class)->tracking($order->fresh());

        $this->assertSame('DEMO-0001', $tracking['tracking_number']);
        $this->assertNull($tracking['tracking_url']);
    }

    public function test_real_tracking_numbers_get_a_tracking_url(): void
    {
        config(['shipping.providers.jnt.tracking_url' => 'https://carrier.test/{tracking}']);

        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PROCESSING);

        app(ShipmentService::class)->handover($order, 'jnt', null, 'JNT-001', $seller);

        $tracking = app(ShipmentService::class)->tracking($order->fresh());

        $this->assertSame('https://carrier.test/JNT-001', $tracking['tracking_url']);
    }

    public function test_other_carrier_requires_a_name(): void
    {
        $seller = $this->makeUser('Seller');
        $order = $this->orderForSeller($seller, OrderStatus::PROCESSING);

        $this->actingAs($seller)
            ->post(route('seller.orders.shipment', $order), [
                'shipping_provider' => 'other',
                'tracking_number' => 'LOCAL-1',
            ])
            ->assertSessionHasErrors('provider_name');

        $this->assertDatabaseCount('shipping_details', 0);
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

    private function addressFor(Order $order): UserAddress
    {
        $address = UserAddress::factory()->create([
            'full_name' => 'Nguyễn Văn A',
            'phone_number' => '0901234567',
            'street_address' => '123 Lê Lợi',
            'province_id' => null,
            'district_id' => null,
            'ward_id' => null,
            'country_id' => null,
        ]);

        $order->update(['shipping_address_id' => $address->id]);

        return $address;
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
