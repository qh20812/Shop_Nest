import { Link } from '@inertiajs/react';
import {
    Bell,
    CreditCard,
    Megaphone,
    Package,
    Receipt,
    ShieldAlert,
    Star,
    Store,
    Tags,
    Trash2,
    Truck,
    Users,
    Wallet,
    type LucideIcon,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import { IconButton } from '@/components/ui/icon-button';
import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';

import styles from './notification.module.css';

type NotificationCategory =
    'order' | 'delivery' | 'promotion' | 'product' | 'review' | 'payment' | 'account' | 'moderation' | 'catalog' | 'wallet' | 'system' | 'general';

type NotificationTone = 'neutral' | 'accent' | 'success' | 'warning' | 'danger';

type NotificationModel = {
    id: number;
    title: string;
    content: string;
    type?: number | string;
    type_label?: string;
    category?: NotificationCategory;
    bucket?: string;
    tone?: NotificationTone;
    is_read: boolean;
    action_url?: string | null;
    created_at?: string | null;
};

type NotificationRowProps = {
    notification: NotificationModel;
    onRead?: (id: number) => void;
    onDelete?: (notification: NotificationModel) => void;
    className?: string;
};

const categoryIcons: Record<NotificationCategory, LucideIcon> = {
    order: Receipt,
    delivery: Truck,
    promotion: Megaphone,
    product: Package,
    review: Star,
    payment: CreditCard,
    account: Store,
    moderation: Users,
    catalog: Tags,
    wallet: Wallet,
    system: ShieldAlert,
    general: Bell,
};

function localeCode(locale: string): string {
    return locale === 'vi' ? 'vi-VN' : 'en-GB';
}

function timeLabel(iso: string | null | undefined, locale: string): string {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return date.toLocaleTimeString(localeCode(locale), { hour: '2-digit', minute: '2-digit' });
}

function fullLabel(iso: string | null | undefined, locale: string): string {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return date.toLocaleString(localeCode(locale), { dateStyle: 'medium', timeStyle: 'short' });
}

/**
 * Stored copy can carry simple emphasis markers; print the words, not the syntax.
 */
function plainText(value: string): string {
    return value
        .replace(/\*\*(.+?)\*\*/g, '$1')
        .replace(/__(.+?)__/g, '$1')
        .replace(/`([^`]+)`/g, '$1');
}

export function NotificationRow({ notification, onRead, onDelete, className }: NotificationRowProps) {
    const { t, locale } = useTranslation();
    const category = notification.category ?? 'general';
    const Icon = categoryIcons[category] ?? Bell;
    const unread = !notification.is_read;
    const tone = notification.tone ?? 'neutral';
    const bucket = notification.bucket && notification.bucket !== 'all' ? notification.bucket : null;
    const categoryLabel = bucket ? t(`notification.tab.${bucket}`) : t(`notification.category.${category}`);

    return (
        <article className={cx(styles.row, className)} data-unread={unread ? 'true' : undefined}>
            <div className={styles.typeCell}>
                <Icon aria-hidden="true" className={styles.typeIcon} data-tone={tone} />
                <div className={styles.typeText}>
                    <span className={styles.typeLabel}>{categoryLabel}</span>
                    {unread ? <span className={styles.unreadLabel}>{t('Unread')}</span> : null}
                </div>
            </div>

            <div className={styles.body}>
                {notification.action_url ? (
                    <Link
                        href={notification.action_url}
                        className={styles.title}
                        onClick={() => {
                            if (unread) {
                                onRead?.(notification.id);
                            }
                        }}
                    >
                        {plainText(notification.title)}
                    </Link>
                ) : unread && onRead ? (
                    <button type="button" className={styles.title} onClick={() => onRead(notification.id)}>
                        {plainText(notification.title)}
                    </button>
                ) : (
                    <span className={styles.title}>{plainText(notification.title)}</span>
                )}

                <p className={styles.content}>{plainText(notification.content)}</p>

                {unread && onRead ? (
                    <div className={styles.actions}>
                        <Button variant="tertiary" size="sm" onClick={() => onRead(notification.id)}>
                            {t('Mark as read')}
                        </Button>
                    </div>
                ) : null}
            </div>

            <div className={styles.meta}>
                <time dateTime={notification.created_at ?? undefined} title={fullLabel(notification.created_at, locale)} className={styles.time}>
                    {timeLabel(notification.created_at, locale)}
                </time>

                {onDelete ? (
                    <IconButton
                        label={t('Delete notification')}
                        size="sm"
                        variant="ghost"
                        className={styles.deleteAction}
                        onClick={() => onDelete(notification)}
                    >
                        <Trash2 aria-hidden="true" />
                    </IconButton>
                ) : null}
            </div>
        </article>
    );
}

export type { NotificationCategory, NotificationModel, NotificationRowProps, NotificationTone };
export default NotificationRow;
