import { Link, usePage } from '@inertiajs/react';
import { Bell, ChevronDown, Lock, MapPin, MessageCircle, Package, Settings, User, Wallet } from 'lucide-react';
import * as React from 'react';

import { AccountHeader } from '@/components/layout/AccountHeader';
import { PageContainer } from '@/components/layout/PageContainer';
import { StorefrontLayout } from '@/components/layout/StorefrontLayout';
import type { BreadcrumbItem } from '@/components/ui/breadcrumbs';
import { Button } from '@/components/ui/button';
import { Sheet } from '@/components/ui/sheet';
import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';

export type AccountNavKey = 'orders' | 'wallet' | 'addresses' | 'profile' | 'password' | 'notifications' | 'messages' | 'settings';

type AccountNavGroupKey = 'shopping' | 'account' | 'preferences';

type AccountNavItem = {
    key: AccountNavKey;
    labelKey: string;
    href: string;
    icon: typeof Package;
    group: AccountNavGroupKey;
};

const accountNav: AccountNavItem[] = [
    { key: 'orders', labelKey: 'Orders', href: '/user/orders', icon: Package, group: 'shopping' },
    { key: 'wallet', labelKey: 'Wallet', href: '/wallet', icon: Wallet, group: 'shopping' },
    { key: 'addresses', labelKey: 'Addresses', href: '/user/addresses', icon: MapPin, group: 'shopping' },
    { key: 'profile', labelKey: 'Profile', href: '/user/profile', icon: User, group: 'account' },
    { key: 'password', labelKey: 'Password', href: '/user/change-password', icon: Lock, group: 'account' },
    { key: 'notifications', labelKey: 'Notifications', href: '/user/notifications', icon: Bell, group: 'account' },
    { key: 'messages', labelKey: 'Messages', href: '/customer/chat', icon: MessageCircle, group: 'account' },
    { key: 'settings', labelKey: 'Settings', href: '/settings/profile', icon: Settings, group: 'preferences' },
];

const accountGroups: Array<{ key: AccountNavGroupKey; labelKey: string }> = [
    { key: 'shopping', labelKey: 'account.group.shopping' },
    { key: 'account', labelKey: 'account.group.account' },
    { key: 'preferences', labelKey: 'account.group.preferences' },
];

function resolveActiveKey(url: string): AccountNavKey | null {
    if (url.startsWith('/settings')) {
        return 'settings';
    }

    if (url.startsWith('/user/orders')) {
        return 'orders';
    }

    if (url.startsWith('/wallet')) {
        return 'wallet';
    }

    if (url.startsWith('/user/addresses')) {
        return 'addresses';
    }

    if (url.startsWith('/user/profile')) {
        return 'profile';
    }

    if (url.startsWith('/user/change-password')) {
        return 'password';
    }

    if (url.startsWith('/user/notifications')) {
        return 'notifications';
    }

    if (url.startsWith('/customer/chat')) {
        return 'messages';
    }

    return null;
}

type AccountPageProps = {
    chatUnreadCount?: number;
    [key: string]: unknown;
};

type AccountLayoutProps = {
    title: React.ReactNode;
    description?: React.ReactNode;
    breadcrumbs?: BreadcrumbItem[];
    actions?: React.ReactNode;
    count?: React.ReactNode;
    subnav?: React.ReactNode;
    active?: AccountNavKey;
    children: React.ReactNode;
    compactFooter?: boolean;
    className?: string;
};

export function AccountLayout({
    title,
    description,
    breadcrumbs,
    actions,
    count,
    subnav,
    active,
    children,
    compactFooter = true,
    className,
}: AccountLayoutProps) {
    const { t } = useTranslation();
    const { url, props } = usePage<AccountPageProps>();
    const resolvedActive = active ?? resolveActiveKey(url);
    const chatUnreadCount = props.chatUnreadCount ?? 0;
    const activeItem = accountNav.find((item) => item.key === resolvedActive);
    const ActiveIcon = activeItem?.icon ?? User;
    const activeLabel = activeItem ? t(activeItem.labelKey) : t('Account');
    const [navOpen, setNavOpen] = React.useState(false);

    const mobileNav = (
        <Button
            type="button"
            variant="secondary"
            size="md"
            className="sn-account__trigger"
            onClick={() => setNavOpen(true)}
            aria-haspopup="dialog"
            aria-expanded={navOpen}
            aria-label={`${t('Account area')}: ${activeLabel}`}
        >
            <ActiveIcon aria-hidden="true" className="sn-account__trigger-icon" />
            <span className="sn-account__trigger-label">{activeLabel}</span>
            <ChevronDown aria-hidden="true" className="sn-account__trigger-chevron" />
        </Button>
    );

    const renderNav = (variant: 'rail' | 'sheet') => (
        <nav
            aria-label={t('Account area')}
            className={cx('sn-account__nav', variant === 'rail' ? 'sn-account__nav--rail' : 'sn-account__nav--sheet')}
        >
            {accountGroups.map((group) => (
                <div key={group.key} className="sn-account__group">
                    <p className="sn-account__group-label">{t(group.labelKey)}</p>
                    {accountNav
                        .filter((item) => item.group === group.key)
                        .map((item) => {
                            const Icon = item.icon;
                            const isActive = item.key === resolvedActive;

                            return (
                                <Link
                                    key={item.key}
                                    href={item.href}
                                    aria-current={isActive ? (item.key === 'settings' ? 'true' : 'page') : undefined}
                                    className="sn-account__tab"
                                    onClick={variant === 'sheet' ? () => setNavOpen(false) : undefined}
                                >
                                    <Icon aria-hidden="true" className="sn-account__tab-icon" />
                                    <span className="sn-account__tab-label">{t(item.labelKey)}</span>
                                    {item.key === 'messages' && chatUnreadCount > 0 ? (
                                        <span className="sn-account__tab-badge">{chatUnreadCount > 9 ? '9+' : chatUnreadCount}</span>
                                    ) : null}
                                </Link>
                            );
                        })}
                </div>
            ))}
        </nav>
    );

    return (
        <StorefrontLayout compactFooter={compactFooter} showChatDock={false}>
            <PageContainer className={cx('sn-account', className)}>
                <AccountHeader
                    breadcrumbs={
                        breadcrumbs ?? [
                            { label: t('Market'), href: '/' },
                            { label: t('Account'), current: true },
                        ]
                    }
                    title={title}
                    description={description}
                    count={count}
                    actions={actions}
                    mobileNav={mobileNav}
                />

                <div className="sn-account__body">
                    {renderNav('rail')}

                    <div className="sn-account__content">
                        {subnav ? <div className="sn-account__subnav">{subnav}</div> : null}
                        {children}
                    </div>
                </div>

                <Sheet open={navOpen} onOpenChange={setNavOpen} side="left" title={t('Account')} description={t('Account area')}>
                    {renderNav('sheet')}
                </Sheet>
            </PageContainer>
        </StorefrontLayout>
    );
}

export type { AccountLayoutProps };
export default AccountLayout;
