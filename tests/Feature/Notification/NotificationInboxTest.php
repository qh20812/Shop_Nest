<?php

namespace Tests\Feature\Notification;

use App\Enums\NotificationType;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NotificationInboxTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Role> */
    private array $roleCache = [];

    private function userWithRole(string $role): User
    {
        $roleModel = $this->roleCache[$role] ??= Role::factory()->create([
            'name' => ['en' => ucfirst($role), 'vi' => $role],
            'description' => ['en' => $role, 'vi' => $role],
        ]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->roles()->attach($roleModel);

        return $user;
    }

    private function notify(User $user, NotificationType $type, bool $read = false, string $title = 'Notification'): Notification
    {
        return Notification::create([
            'user_id' => $user->id,
            'title' => $title,
            'content' => 'Body',
            'type' => $type->value,
            'is_read' => $read,
            'action_url' => null,
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
        ]);
    }

    #[Test]
    public function customer_inbox_uses_account_layout_and_customer_tabs(): void
    {
        $customer = $this->userWithRole('customer');

        $this->notify($customer, NotificationType::CUSTOMER_ORDER_STATUS);
        $this->notify($customer, NotificationType::CUSTOMER_PROMOTION);
        $this->notify($customer, NotificationType::SYSTEM_MAINTENANCE, true);
        $this->notify($customer, NotificationType::WALLET_TOPUP_APPROVED);
        $this->notify($customer, NotificationType::SELLER_ORDER_UPDATE);

        $response = $this->actingAs($customer)->get('/user/notifications');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Notification/Index')
            ->where('role', 'customer')
            ->where('layout', 'account')
            ->where('workspace_home', null)
            ->where('tabs', ['all', 'unread', 'order', 'promotion', 'update'])
            ->where('filters.tab', 'all')
            ->where('unread_count', 3)
            ->where('total_count', 4)
            ->has('notifications', 4)
            ->where('notifications', function ($notifications): bool {
                $categories = collect($notifications)->pluck('category')->sort()->values()->all();
                $buckets = collect($notifications)->pluck('bucket')->sort()->unique()->values()->all();

                return $categories === ['order', 'promotion', 'system', 'wallet']
                    && $buckets === ['order', 'promotion', 'update'];
            }));
    }

    #[Test]
    public function workspace_roles_use_workspace_layout_and_their_own_tabs(): void
    {
        $cases = [
            'admin' => ['/admin/dashboard', ['all', 'unread', 'moderation', 'order', 'catalog', 'wallet', 'system'], 'system'],
            'seller' => ['/seller/dashboard', ['all', 'unread', 'order', 'product', 'review', 'payment', 'account'], 'account'],
            'shipper' => [null, ['all', 'unread', 'delivery', 'payment', 'system'], 'system'],
        ];

        foreach ($cases as $role => [$workspaceHome, $tabs, $bucket]) {
            $user = $this->userWithRole($role);
            $this->notify($user, NotificationType::SYSTEM_MAINTENANCE);

            $response = $this->actingAs($user)->get('/user/notifications');

            $response->assertOk();
            $response->assertInertia(fn (Assert $page) => $page
                ->component('Notification/Index')
                ->where('role', $role)
                ->where('layout', 'workspace')
                ->where('workspace_home', $workspaceHome)
                ->where('tabs', $tabs)
                ->has('notifications', 1)
                ->where('notifications.0.bucket', $bucket));
        }
    }

    #[Test]
    public function role_tab_filters_only_the_selected_group(): void
    {
        $customer = $this->userWithRole('customer');

        $this->notify($customer, NotificationType::CUSTOMER_ORDER_STATUS);
        $this->notify($customer, NotificationType::CUSTOMER_PROMOTION);
        $this->notify($customer, NotificationType::SYSTEM_MAINTENANCE);

        $this->actingAs($customer)
            ->get('/user/notifications?tab=order')
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.tab', 'order')
                ->has('notifications', 1)
                ->where('notifications.0.category', 'order'));

        $this->actingAs($customer)
            ->get('/user/notifications?tab=unknown')
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.tab', 'all')
                ->has('notifications', 3));
    }

    #[Test]
    public function counts_and_mark_all_are_scoped_to_the_current_role(): void
    {
        $customer = $this->userWithRole('customer');
        $customerNotification = $this->notify($customer, NotificationType::CUSTOMER_ORDER_STATUS);
        $foreignNotification = $this->notify($customer, NotificationType::SELLER_ORDER_UPDATE);

        $this->actingAs($customer)
            ->get('/user/notifications')
            ->assertInertia(fn (Assert $page) => $page
                ->where('unread_count', 1)
                ->where('total_count', 1));

        $this->actingAs($customer)->post('/user/notifications/mark-all-read')->assertRedirect();

        $this->assertTrue($customerNotification->fresh()->is_read);
        $this->assertFalse($foreignNotification->fresh()->is_read);
    }

    #[Test]
    public function title_click_mark_read_requires_ownership(): void
    {
        $owner = $this->userWithRole('customer');
        $other = $this->userWithRole('customer');
        $notification = $this->notify($owner, NotificationType::CUSTOMER_ORDER_STATUS);

        $this->actingAs($other)
            ->post("/user/notifications/{$notification->notification_id}/read")
            ->assertForbidden();

        $this->actingAs($owner)
            ->post("/user/notifications/{$notification->notification_id}/read")
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertTrue($notification->fresh()->is_read);
    }

    #[Test]
    public function deleting_a_notification_requires_ownership(): void
    {
        $owner = $this->userWithRole('customer');
        $other = $this->userWithRole('customer');
        $notification = $this->notify($owner, NotificationType::CUSTOMER_PROMOTION);
        $otherNotification = $this->notify($other, NotificationType::CUSTOMER_PROMOTION);

        $this->actingAs($other)
            ->delete("/api/notifications/{$notification->notification_id}")
            ->assertForbidden();

        $this->actingAs($owner)
            ->delete("/api/notifications/{$notification->notification_id}")
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('notifications', ['notification_id' => $notification->notification_id]);
        $this->assertDatabaseHas('notifications', ['notification_id' => $otherNotification->notification_id]);
    }
}
