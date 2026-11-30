import { Head, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import { BellOff, CheckCheck } from 'lucide-react';
import * as React from 'react';

import { ConfirmDialog } from '@/components/feedback/ConfirmDialog';
import { AccountLayout } from '@/components/layout/AccountLayout';
import { PageHeader } from '@/components/layout/PageHeader';
import WorkspaceLayout from '@/components/layout/WorkspaceLayout';
import { NotificationRow, type NotificationModel } from '@/components/notification/NotificationRow';
import { Button } from '@/components/ui/button';
import { Tabs } from '@/components/ui/tabs';
import { useToast } from '@/components/ui/toast';
import { Heading, Text } from '@/components/ui/typography';
import { useTranslation } from '@/lib/i18n';

import styles from './Notification.module.css';

type NotificationLayout = 'account' | 'workspace';

type PageProps = {
    role?: string;
    layout?: NotificationLayout;
    workspace_home?: string | null;
    tabs?: string[];
    notifications?: NotificationModel[];
    filters?: { tab?: string };
    unread_count?: number;
    total_count?: number;
} & Record<string, unknown>;

type DayGroup = {
    key: string;
    label: string;
    items: NotificationModel[];
};

const emptyCopyKeys: Record<string, string> = {
    customer: 'notification.empty.customer',
    seller: 'notification.empty.seller',
    admin: 'notification.empty.admin',
    shipper: 'notification.empty.shipper',
};

function dayKey(iso?: string | null): string {
    if (!iso) {
        return 'unknown';
    }

    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return 'unknown';
    }

    return `${date.getFullYear()}-${date.getMonth()}-${date.getDate()}`;
}

function dayLabel(iso: string | null | undefined, today: string, yesterday: string, locale: string): string {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    const now = new Date();
    const yesterdayDate = new Date();
    yesterdayDate.setDate(now.getDate() - 1);

    if (date.toDateString() === now.toDateString()) {
        return today;
    }

    if (date.toDateString() === yesterdayDate.toDateString()) {
        return yesterday;
    }

    return date.toLocaleDateString(locale === 'vi' ? 'vi-VN' : 'en-GB');
}

function buildGroups(notifications: NotificationModel[], labels: { today: string; yesterday: string }, locale: string): DayGroup[] {
    const buckets = new Map<string, DayGroup>();

    notifications.forEach((notification) => {
        const key = dayKey(notification.created_at);

        if (!buckets.has(key)) {
            buckets.set(key, {
                key,
                label: dayLabel(notification.created_at, labels.today, labels.yesterday, locale),
                items: [],
            });
        }

        buckets.get(key)?.items.push(notification);
    });

    return Array.from(buckets.values());
}

export default function NotificationIndex() {
    const { t, locale } = useTranslation();
    const props = usePage<PageProps>().props;
    const {
        role = 'customer',
        layout = 'account',
        workspace_home: workspaceHome = null,
        tabs = ['all', 'unread'],
        notifications = [],
        filters = {},
        unread_count: unreadProp = 0,
        total_count: totalProp = 0,
    } = props;
    const { success, error: showError } = useToast();
    const [items, setItems] = React.useState<NotificationModel[]>(notifications);
    const [unreadCount, setUnreadCount] = React.useState(unreadProp);
    const [totalCount, setTotalCount] = React.useState(totalProp);
    const [markingAll, setMarkingAll] = React.useState(false);
    const [pendingDelete, setPendingDelete] = React.useState<NotificationModel | null>(null);
    const [deleting, setDeleting] = React.useState(false);
    const activeTab = filters.tab ?? 'all';

    React.useEffect(() => {
        setItems(notifications);
        setUnreadCount(unreadProp);
        setTotalCount(totalProp);
    }, [notifications, unreadProp, totalProp]);

    const tabItems = tabs.map((value) => ({
        value,
        label: t(`notification.tab.${value}`),
    }));

    const groups = buildGroups(items, { today: t('Today'), yesterday: t('Yesterday') }, locale);
    const countLabel = unreadCount > 0 ? t(':count unread', { count: unreadCount }) : t(':count notifications', { count: totalCount });
    const emptyCopyKey = emptyCopyKeys[role] ?? emptyCopyKeys.customer;

    const changeTab = (tab: string) => {
        router.get('/user/notifications', { tab }, { preserveScroll: true, preserveState: true, replace: true });
    };

    const markRead = (id: number) => {
        const item = items.find((notification) => notification.id === id);

        if (!item || item.is_read) {
            return;
        }

        axios
            .post(`/user/notifications/${id}/read`)
            .then(() => {
                setUnreadCount((current) => Math.max(0, current - 1));

                if (activeTab === 'unread') {
                    setItems((current) => current.filter((notification) => notification.id !== id));
                } else {
                    setItems((current) =>
                        current.map((notification) => (notification.id === id ? { ...notification, is_read: true } : notification)),
                    );
                }
            })
            .catch(() => showError(t('Could not mark the notification')));
    };

    const markAllRead = () => {
        if (unreadCount === 0) {
            return;
        }

        setMarkingAll(true);
        router.post(
            '/user/notifications/mark-all-read',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setUnreadCount(0);

                    if (activeTab === 'unread') {
                        setItems([]);
                    } else {
                        setItems((current) => current.map((notification) => ({ ...notification, is_read: true })));
                    }

                    success(t('All notifications marked as read'));
                },
                onError: () => showError(t('Could not update notifications')),
                onFinish: () => setMarkingAll(false),
            },
        );
    };

    const requestDelete = (notification: NotificationModel) => {
        setPendingDelete(notification);
    };

    const deleteNotification = async () => {
        if (!pendingDelete) {
            return;
        }

        setDeleting(true);

        try {
            await axios.delete(`/api/notifications/${pendingDelete.id}`);
            const wasUnread = !pendingDelete.is_read;

            setItems((current) => current.filter((notification) => notification.id !== pendingDelete.id));
            setTotalCount((current) => Math.max(0, current - 1));

            if (wasUnread) {
                setUnreadCount((current) => Math.max(0, current - 1));
            }

            setPendingDelete(null);
            success(t('Notification deleted'));
        } catch {
            showError(t('Could not delete the notification'));
        } finally {
            setDeleting(false);
        }
    };

    const body = (
        <div className={styles.page}>
            <Tabs items={tabItems} value={activeTab} onValueChange={changeTab} variant="filter" ariaLabel={t('Filter notifications')} />

            {items.length === 0 ? (
                <div className={styles.empty}>
                    <BellOff aria-hidden="true" className={styles.emptyIcon} />
                    <Heading level={2} className={styles.emptyTitle}>
                        {totalCount === 0 ? t('No notifications') : t('No notifications match this filter')}
                    </Heading>
                    <Text size="body-md" tone="muted" className={styles.emptyText}>
                        {totalCount === 0 ? t(emptyCopyKey) : t('Try a different filter or view everything.')}
                    </Text>
                    {totalCount > 0 && activeTab !== 'all' ? (
                        <div className={styles.emptyActions}>
                            <Button variant="secondary" size="sm" onClick={() => changeTab('all')}>
                                {t('View all')}
                            </Button>
                        </div>
                    ) : null}
                </div>
            ) : (
                <div className={styles.ledger}>
                    {groups.map((group) => (
                        <section key={group.key} className={styles.group}>
                            <h2 className={styles.groupTitle}>{group.label}</h2>
                            <div className={styles.rows}>
                                {group.items.map((notification) => (
                                    <NotificationRow key={notification.id} notification={notification} onRead={markRead} onDelete={requestDelete} />
                                ))}
                            </div>
                        </section>
                    ))}
                </div>
            )}

            {totalCount > 0 && activeTab === 'all' ? <p className={styles.fineprint}>{t('Showing the 100 most recent notifications.')}</p> : null}
        </div>
    );

    const dialog = (
        <ConfirmDialog
            open={pendingDelete !== null}
            onOpenChange={(open) => {
                if (!open) {
                    setPendingDelete(null);
                }
            }}
            title={t('Delete this notification?')}
            description={t('The notification will be removed. This cannot be undone.')}
            confirmLabel={t('Delete')}
            loading={deleting}
            onConfirm={deleteNotification}
        />
    );

    if (layout === 'workspace') {
        return (
            <WorkspaceLayout>
                <Head title={t('Notifications')} />
                <PageHeader
                    breadcrumbs={
                        workspaceHome
                            ? [
                                  { label: t('Dashboard'), href: workspaceHome },
                                  { label: t('Notifications'), current: true },
                              ]
                            : undefined
                    }
                    title={t('Notifications')}
                    count={countLabel}
                    actions={
                        <Button
                            variant="secondary"
                            size="sm"
                            leftIcon={CheckCheck}
                            loading={markingAll}
                            disabled={unreadCount === 0}
                            onClick={markAllRead}
                        >
                            {t('Mark all as read')}
                        </Button>
                    }
                />
                {body}
                {dialog}
            </WorkspaceLayout>
        );
    }

    return (
        <AccountLayout
            active="notifications"
            breadcrumbs={[{ label: t('Market'), href: '/' }, { label: t('Account') }, { label: t('Notifications'), current: true }]}
            title={t('Notifications')}
            count={countLabel}
            actions={
                <Button variant="secondary" size="sm" leftIcon={CheckCheck} loading={markingAll} disabled={unreadCount === 0} onClick={markAllRead}>
                    {t('Mark all as read')}
                </Button>
            }
        >
            <Head title={t('Notifications')} />
            {body}
            {dialog}
        </AccountLayout>
    );
}
