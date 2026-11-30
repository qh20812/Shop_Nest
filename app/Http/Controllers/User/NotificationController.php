<?php

namespace App\Http\Controllers\User;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $role = $this->roleFor($user);
        $tabs = $this->tabsFor($role);
        $tab = (string) $request->query('tab', 'all');

        if (! in_array($tab, $tabs, true)) {
            $tab = 'all';
        }

        $base = Notification::query()->where('user_id', $user->id);
        $roleTypes = NotificationType::forRole($role);

        if ($roleTypes !== []) {
            $base->whereIn('type', array_map(fn (NotificationType $type) => $type->value, $roleTypes));
        }

        $unreadCount = (clone $base)->where('is_read', false)->count();
        $totalCount = (clone $base)->count();

        $query = (clone $base)->latest();

        if ($tab === 'unread') {
            $query->where('is_read', false);
        } elseif ($tab !== 'all') {
            $groupTypes = $this->groupTypes($role, $tab);

            if ($groupTypes !== []) {
                $query->whereIn('type', array_map(fn (NotificationType $type) => $type->value, $groupTypes));
            }
        }

        $buckets = $this->bucketsFor($role);

        $notifications = $query->limit(100)->get()->map(function (Notification $notification) use ($buckets) {
            $type = $notification->type;

            return [
                'id' => $notification->getKey(),
                'title' => $notification->title,
                'content' => $notification->content,
                'type' => $type->value,
                'type_label' => $type->label(),
                'category' => $type->category(),
                'bucket' => $buckets[$type->value] ?? 'all',
                'tone' => $type->tone(),
                'is_read' => $notification->is_read,
                'action_url' => $notification->action_url,
                'created_at' => $notification->created_at?->toIso8601String(),
            ];
        });

        return Inertia::render('Notification/Index', [
            'role' => $role,
            'layout' => in_array($role, ['admin', 'seller', 'shipper'], true) ? 'workspace' : 'account',
            'workspace_home' => $this->workspaceHome($role),
            'tabs' => $tabs,
            'notifications' => $notifications,
            'filters' => ['tab' => $tab],
            'unread_count' => $unreadCount,
            'total_count' => $totalCount,
        ]);
    }

    public function markAllRead(Request $request)
    {
        $user = $request->user();
        $role = $this->roleFor($user);
        $query = Notification::query()
            ->where('user_id', $user->id)
            ->where('is_read', false);

        $roleTypes = NotificationType::forRole($role);

        if ($roleTypes !== []) {
            $query->whereIn('type', array_map(fn (NotificationType $type) => $type->value, $roleTypes));
        }

        $query->update([
            'is_read' => true,
            'read_at' => now(),
        ]);

        return back();
    }

    public function markRead(Request $request, Notification $notification)
    {
        if ($notification->user_id !== $request->user()->id) {
            abort(403);
        }

        $notification->markAsRead();

        return response()->json(['success' => true]);
    }

    private function roleFor(User $user): string
    {
        return $user->role_name ?? 'customer';
    }

    private function workspaceHome(string $role): ?string
    {
        return match ($role) {
            'admin' => '/admin/dashboard',
            'seller' => '/seller/dashboard',
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    private function tabsFor(string $role): array
    {
        return match ($role) {
            'admin' => ['all', 'unread', 'moderation', 'order', 'catalog', 'wallet', 'system'],
            'seller' => ['all', 'unread', 'order', 'product', 'review', 'payment', 'account'],
            'shipper' => ['all', 'unread', 'delivery', 'payment', 'system'],
            default => ['all', 'unread', 'order', 'promotion', 'update'],
        };
    }

    /**
     * @return list<NotificationType>
     */
    private function groupTypes(string $role, string $tab): array
    {
        $groups = match ($role) {
            'admin' => [
                'moderation' => [
                    NotificationType::ADMIN_USER_ACTIVITY,
                    NotificationType::ADMIN_PRODUCT_REVIEW,
                    NotificationType::ADMIN_USER_MODERATION,
                ],
                'order' => [NotificationType::ADMIN_ORDER_MANAGEMENT],
                'catalog' => [NotificationType::ADMIN_CATALOG_MANAGEMENT],
                'wallet' => [
                    NotificationType::ADMIN_WALLET_TOPUP,
                    NotificationType::WALLET_TOPUP_APPROVED,
                    NotificationType::WALLET_TOPUP_REJECTED,
                ],
                'system' => [
                    NotificationType::ADMIN_SYSTEM_ALERT,
                    NotificationType::SYSTEM_MAINTENANCE,
                    NotificationType::SECURITY_ALERT,
                ],
            ],
            'seller' => [
                'order' => [NotificationType::SELLER_ORDER_UPDATE],
                'product' => [NotificationType::SELLER_PRODUCT_APPROVAL],
                'review' => [NotificationType::SELLER_REVIEW_RECEIVED],
                'payment' => [
                    NotificationType::SELLER_PAYMENT_RECEIVED,
                    NotificationType::WALLET_TOPUP_APPROVED,
                    NotificationType::WALLET_TOPUP_REJECTED,
                ],
                'account' => [NotificationType::SELLER_ACCOUNT_STATUS, NotificationType::SYSTEM_MAINTENANCE],
            ],
            'shipper' => [
                'delivery' => [NotificationType::SHIPPER_ORDER_ASSIGNED, NotificationType::SHIPPER_DELIVERY_UPDATE],
                'payment' => [
                    NotificationType::SHIPPER_PAYMENT_UPDATE,
                    NotificationType::WALLET_TOPUP_APPROVED,
                    NotificationType::WALLET_TOPUP_REJECTED,
                ],
                'system' => [NotificationType::SYSTEM_MAINTENANCE, NotificationType::SECURITY_ALERT],
            ],
            default => [
                'order' => [NotificationType::CUSTOMER_ORDER_STATUS, NotificationType::CUSTOMER_DELIVERY_UPDATE],
                'promotion' => [NotificationType::CUSTOMER_PROMOTION],
                'update' => [
                    NotificationType::CUSTOMER_REVIEW_REMINDER,
                    NotificationType::SYSTEM_MAINTENANCE,
                    NotificationType::SECURITY_ALERT,
                    NotificationType::WALLET_TOPUP_APPROVED,
                    NotificationType::WALLET_TOPUP_REJECTED,
                ],
            ],
        };

        return $groups[$tab] ?? [];
    }

    /**
     * The role tab a notification type belongs to, so row labels use the strip's vocabulary.
     *
     * @return array<int, string> type value => tab key
     */
    private function bucketsFor(string $role): array
    {
        $buckets = [];

        foreach ($this->tabsFor($role) as $tab) {
            if ($tab === 'all' || $tab === 'unread') {
                continue;
            }

            foreach ($this->groupTypes($role, $tab) as $type) {
                $buckets[$type->value] ??= $tab;
            }
        }

        return $buckets;
    }
}
