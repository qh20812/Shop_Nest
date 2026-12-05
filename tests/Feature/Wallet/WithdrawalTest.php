<?php

namespace Tests\Feature\Wallet;

use App\Models\Role;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\WalletWithdrawal;
use App\Services\WalletService;
use App\Services\WalletWithdrawalService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Tests\TestCase;

class WithdrawalTest extends TestCase
{
    use RefreshDatabase;

    private WalletWithdrawalService $withdrawalService;

    private WalletService $walletService;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->withdrawalService = app(WalletWithdrawalService::class);
        $this->walletService = app(WalletService::class);

        $this->seller = User::factory()->create();
        $this->seller->roles()->attach(Role::where('name->en', 'Seller')->first());

        $wallet = $this->walletService->forUser($this->seller->id);
        $this->walletService->credit($wallet->wallet_id, 500_000, WalletTransaction::TYPE_ADJUSTMENT, 'Test balance');
    }

    public function test_request_holds_the_amount_and_creates_a_pending_withdrawal(): void
    {
        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());

        $this->assertSame(WalletWithdrawal::STATUS_PENDING, $withdrawal->status);
        $this->assertSame(200_000.0, (float) $withdrawal->amount);
        $this->assertSame(300_000.0, (float) $this->walletService->forUser($this->seller->id)->balance);

        $debit = WalletTransaction::where('type', WalletTransaction::TYPE_WITHDRAWAL)->firstOrFail();
        $this->assertSame(200_000.0, (float) $debit->amount);
        $this->assertSame('debit', $debit->direction);
        $this->assertSame($withdrawal->withdrawal_id, $debit->reference_id);
    }

    public function test_only_one_withdrawal_can_be_pending_at_a_time(): void
    {
        $this->withdrawalService->create($this->seller, 100_000, $this->bankDetails());

        $this->expectException(InvalidArgumentException::class);

        $this->withdrawalService->create($this->seller, 100_000, $this->bankDetails());
    }

    public function test_request_cannot_exceed_the_balance(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->withdrawalService->create($this->seller, 900_000, $this->bankDetails());
    }

    public function test_request_must_meet_the_minimum_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->withdrawalService->create($this->seller, 10_000, $this->bankDetails());
    }

    public function test_only_sellers_can_withdraw(): void
    {
        $customer = User::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->withdrawalService->create($customer, 100_000, $this->bankDetails());
    }

    public function test_cancelling_returns_the_held_amount(): void
    {
        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());

        $cancelled = $this->withdrawalService->cancel($this->seller, $withdrawal);

        $this->assertSame(WalletWithdrawal::STATUS_CANCELLED, $cancelled->status);
        $this->assertSame(500_000.0, (float) $this->walletService->forUser($this->seller->id)->balance);
        $this->assertSame(
            1,
            WalletTransaction::where('type', WalletTransaction::TYPE_WITHDRAWAL_REFUND)->count()
        );
    }

    public function test_admin_marking_paid_keeps_the_money_out_of_the_wallet(): void
    {
        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());
        $admin = $this->makeAdmin();

        $paid = $this->withdrawalService->markPaid($admin, $withdrawal);

        $this->assertSame(WalletWithdrawal::STATUS_PAID, $paid->status);
        $this->assertNotNull($paid->paid_at);
        $this->assertSame($admin->id, $paid->reviewed_by);
        $this->assertSame(300_000.0, (float) $this->walletService->forUser($this->seller->id)->balance);
    }

    public function test_admin_rejection_returns_the_held_amount(): void
    {
        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());
        $admin = $this->makeAdmin();

        $rejected = $this->withdrawalService->reject($admin, $withdrawal, 'Bank details do not match');

        $this->assertSame(WalletWithdrawal::STATUS_REJECTED, $rejected->status);
        $this->assertSame('Bank details do not match', $rejected->reject_reason);
        $this->assertSame(500_000.0, (float) $this->walletService->forUser($this->seller->id)->balance);
    }

    public function test_paid_withdrawal_cannot_be_rejected_afterwards(): void
    {
        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());
        $admin = $this->makeAdmin();

        $this->withdrawalService->markPaid($admin, $withdrawal);

        $this->expectException(InvalidArgumentException::class);

        $this->withdrawalService->reject($admin, $withdrawal, 'Too late');
    }

    public function test_withdrawal_endpoint_rejects_customers(): void
    {
        $customer = User::factory()->create();
        $customer->roles()->attach(Role::where('name->en', 'Customer')->firstOrFail());

        $response = $this->actingAs($customer)->postJson(route('wallet.withdrawals.store'), [
            'amount' => 100_000,
            ...$this->bankDetails(),
        ]);

        $response->assertStatus(422)->assertJson(['success' => false]);
        $this->assertSame(0, WalletWithdrawal::count());
    }

    public function test_withdrawal_endpoint_creates_a_request_for_sellers(): void
    {
        $response = $this->actingAs($this->seller)->postJson(route('wallet.withdrawals.store'), [
            'amount' => 150_000,
            ...$this->bankDetails(),
        ]);

        $response->assertCreated()->assertJson(['success' => true]);
        $this->assertSame(1, WalletWithdrawal::where('user_id', $this->seller->id)->count());
    }

    public function test_only_the_owner_can_cancel_a_withdrawal(): void
    {
        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());

        $otherSeller = User::factory()->create();
        $otherSeller->roles()->attach(Role::where('name->en', 'Seller')->first());

        $this->expectException(InvalidArgumentException::class);

        $this->withdrawalService->cancel($otherSeller, $withdrawal);
    }

    public function test_paid_withdrawal_cannot_be_cancelled(): void
    {
        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());
        $this->withdrawalService->markPaid($this->makeAdmin(), $withdrawal);

        $this->expectException(InvalidArgumentException::class);

        $this->withdrawalService->cancel($this->seller, $withdrawal);
    }

    public function test_request_cannot_exceed_the_configured_maximum(): void
    {
        config(['wallet.withdrawal.max_amount' => 100_000]);

        $this->expectException(InvalidArgumentException::class);

        $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());
    }

    public function test_locked_wallet_cannot_request_a_withdrawal(): void
    {
        $this->walletService->forUser($this->seller->id)->update(['status' => 'suspended']);

        $this->expectException(InvalidArgumentException::class);

        $this->withdrawalService->create($this->seller, 100_000, $this->bankDetails());
    }

    public function test_admin_queue_page_renders(): void
    {
        $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('admin.wallet-withdrawals.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('Admin/WalletWithdrawals/Index')
                ->where('adminWalletQueue.withdrawals', 1)
                ->where('adminWalletQueue.topups', 0));
    }

    public function test_admin_queue_counts_are_not_shared_with_sellers(): void
    {
        $this->actingAs($this->seller)
            ->get(route('wallet.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia->where('adminWalletQueue', null));
    }

    public function test_admin_index_json_exposes_pending_withdrawals_and_counts(): void
    {
        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());
        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->getJson(route('admin.wallet-withdrawals.index'));

        $response->assertOk()->assertJson([
            'success' => true,
            'statusCounts' => ['pending' => 1],
        ]);
        $this->assertSame($withdrawal->withdrawal_id, $response->json('data.0.withdrawal_id'));
    }

    public function test_another_seller_cannot_read_a_withdrawal(): void
    {
        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());

        $otherSeller = User::factory()->create();
        $otherSeller->roles()->attach(Role::where('name->en', 'Seller')->first());

        $this->actingAs($otherSeller)
            ->getJson(route('wallet.withdrawals.show', $withdrawal))
            ->assertForbidden();
    }

    public function test_admin_paid_endpoint_marks_the_request_paid(): void
    {
        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());
        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->postJson(route('admin.wallet-withdrawals.paid', $withdrawal));

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertSame(WalletWithdrawal::STATUS_PAID, $withdrawal->fresh()->status);
        $this->assertSame(300_000.0, (float) $this->walletService->forUser($this->seller->id)->balance);
    }

    public function test_admin_reject_endpoint_returns_the_money_and_records_the_reason(): void
    {
        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());
        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->postJson(
            route('admin.wallet-withdrawals.reject', $withdrawal),
            ['reason' => 'Account name mismatch']
        );

        $response->assertOk()->assertJson(['success' => true]);

        $fresh = $withdrawal->fresh();
        $this->assertSame(WalletWithdrawal::STATUS_REJECTED, $fresh->status);
        $this->assertSame('Account name mismatch', $fresh->reject_reason);
        $this->assertSame(500_000.0, (float) $this->walletService->forUser($this->seller->id)->balance);
    }

    public function test_paying_twice_returns_a_validation_error(): void
    {
        $withdrawal = $this->withdrawalService->create($this->seller, 200_000, $this->bankDetails());
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->postJson(route('admin.wallet-withdrawals.paid', $withdrawal))
            ->assertOk();

        $this->actingAs($admin)
            ->postJson(route('admin.wallet-withdrawals.paid', $withdrawal))
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_customer_cannot_access_the_admin_queue(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('admin.wallet-withdrawals.index'))
            ->assertRedirect();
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

    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('name->en', 'Admin')->first());

        return $admin;
    }
}
