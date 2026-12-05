import * as React from 'react';

import { AccountLayout } from '@/components/layout/AccountLayout';
import { PageHeader } from '@/components/layout/PageHeader';
import WorkspaceLayout from '@/components/layout/WorkspaceLayout';
import { useTranslation } from '@/lib/i18n';

import SettingsTabs, { type SettingsScope } from '@/pages/Settings/SettingsTabs';
import styles from '@/pages/Settings/settings.module.css';

type SettingsShellProps = {
    scope?: SettingsScope;
    basePath?: string;
    title: React.ReactNode;
    description?: React.ReactNode;
    actions?: React.ReactNode;
    children: React.ReactNode;
};

/**
 * Shared wrapper for the account, seller and admin settings pages.
 *
 * Customers keep the account masthead plus the settings subnav. Workspace
 * roles use the workspace page header with the same underline tabs, so the
 * settings pages never drop an admin or seller into the storefront shell.
 */
export function SettingsShell({ scope = 'account', basePath = '/settings', title, description, actions, children }: SettingsShellProps) {
    const { t } = useTranslation();

    if (scope === 'account') {
        return (
            <AccountLayout
                active="settings"
                breadcrumbs={[{ label: t('Market'), href: '/' }, { label: t('Account') }, { label: t('Settings'), current: true }]}
                title={title}
                description={description}
                actions={actions}
                subnav={<SettingsTabs scope={scope} basePath={basePath} />}
            >
                {children}
            </AccountLayout>
        );
    }

    const home = scope === 'admin' ? '/admin/dashboard' : '/seller/dashboard';

    return (
        <WorkspaceLayout>
            <div className={styles.page}>
                <PageHeader
                    breadcrumbs={[
                        { label: t('Dashboard'), href: home },
                        { label: t('Settings'), current: true },
                    ]}
                    title={title}
                    description={description}
                    actions={actions}
                />
                <SettingsTabs scope={scope} basePath={basePath} />
                {children}
            </div>
        </WorkspaceLayout>
    );
}

export type { SettingsShellProps };
export default SettingsShell;
