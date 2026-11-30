import { Link, usePage } from '@inertiajs/react';

import styles from './settings.module.css';

const settingsTabs = [
    { href: '/settings/profile', label: 'Hồ sơ' },
    { href: '/settings/password', label: 'Mật khẩu' },
    { href: '/settings/appearance', label: 'Giao diện' },
];

export function SettingsTabs() {
    const { url } = usePage();

    return (
        <nav aria-label="Cài đặt tài khoản" className={styles.tabs}>
            {settingsTabs.map((tab) => {
                const active = url.startsWith(tab.href);

                return (
                    <Link key={tab.href} href={tab.href} aria-current={active ? 'page' : undefined} className={styles.tab}>
                        <span>{tab.label}</span>
                    </Link>
                );
            })}
        </nav>
    );
}

export default SettingsTabs;
