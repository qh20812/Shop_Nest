import { Link, usePage } from '@inertiajs/react';

import { useTranslation } from '@/lib/i18n';

import styles from '@/pages/Settings/settings.module.css';

export type SettingsScope = 'account' | 'seller' | 'admin';

type SettingsTabKey = 'profile' | 'shop' | 'payments' | 'notifications' | 'password' | 'appearance' | 'system';

const tabKeys: Record<SettingsScope, SettingsTabKey[]> = {
    account: ['profile', 'password', 'appearance'],
    seller: ['profile', 'shop', 'payments', 'notifications', 'password', 'appearance'],
    admin: ['profile', 'system', 'password', 'appearance'],
};

const tabLabels: Record<SettingsTabKey, string> = {
    profile: 'Profile',
    shop: 'Shop Profile',
    payments: 'Payments',
    notifications: 'Notifications',
    password: 'Password',
    appearance: 'Appearance',
    system: 'System',
};

type SettingsTabsProps = {
    scope?: SettingsScope;
    basePath?: string;
};

export function SettingsTabs({ scope = 'account', basePath = '/settings' }: SettingsTabsProps) {
    const { t } = useTranslation();
    const { url } = usePage();
    const path = url.split('?')[0];

    return (
        <nav aria-label={t('Settings')} className={styles.tabs}>
            {tabKeys[scope].map((key) => {
                const href = `${basePath}/${key}`;
                const active = path === href || path.startsWith(`${href}/`);

                return (
                    <Link key={key} href={href} aria-current={active ? 'page' : undefined} className={styles.tab}>
                        <span>{t(tabLabels[key])}</span>
                    </Link>
                );
            })}
        </nav>
    );
}

export default SettingsTabs;
