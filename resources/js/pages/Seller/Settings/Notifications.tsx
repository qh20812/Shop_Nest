import { Head, useForm, usePage } from '@inertiajs/react';
import { Save } from 'lucide-react';
import * as React from 'react';

import { SettingsShell } from '@/components/layout/SettingsShell';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import { useTranslation } from '@/lib/i18n';

import styles from '@/pages/Settings/settings.module.css';

interface PageProps extends Record<string, unknown> {
    preferences: {
        low_stock: boolean;
        earnings: boolean;
        payouts: boolean;
        shop_status: boolean;
    };
    settingsScope?: 'seller';
    settingsBaseUrl?: string;
}

const preferenceKeys = [
    { key: 'low_stock', label: 'Low stock alerts', description: 'Email warning when a variant drops below the stock threshold.' },
    { key: 'earnings', label: 'Earnings credited', description: 'Email and in-app notice when a delivered order credits your wallet.' },
    { key: 'payouts', label: 'Payout updates', description: 'Email and in-app notice when a withdrawal is paid or rejected.' },
    { key: 'shop_status', label: 'Shop status', description: 'Email and in-app notice when ShopNest approves, rejects or suspends your shop.' },
] as const;

export default function SellerNotificationSettings() {
    const { t } = useTranslation();
    const { preferences, settingsBaseUrl = '/seller/settings' } = usePage<PageProps>().props;

    const { data, setData, put, processing, recentlySuccessful } = useForm({
        preferences: {
            low_stock: preferences.low_stock,
            earnings: preferences.earnings,
            payouts: preferences.payouts,
            shop_status: preferences.shop_status,
        },
    });

    const handleSubmit = (event: React.FormEvent) => {
        event.preventDefault();
        put(`${settingsBaseUrl}/notifications`, { preserveScroll: true });
    };

    return (
        <SettingsShell
            scope="seller"
            basePath={settingsBaseUrl}
            title={t('Notifications')}
            description={t('Choose which seller updates reach you by email and in the notification inbox.')}
        >
            <Head title={t('Notification settings')} />

            <div className={styles.stack}>
                <form onSubmit={handleSubmit}>
                    <Card padding="lg">
                        <div className={styles.formStack}>
                            <h2 className={styles.cardTitle}>{t('Seller notifications')}</h2>
                            <p className={styles.noteText}>
                                {t('Each switch turns off every channel for that category, including the notification inbox.')}
                            </p>

                            <div className={styles.themeList}>
                                {preferenceKeys.map((item) => (
                                    <Switch
                                        key={item.key}
                                        checked={data.preferences[item.key]}
                                        onCheckedChange={(checked) =>
                                            setData('preferences', {
                                                ...data.preferences,
                                                [item.key]: checked,
                                            })
                                        }
                                        label={t(item.label)}
                                        description={t(item.description)}
                                    />
                                ))}
                            </div>

                            <div className={styles.formFooter}>
                                {recentlySuccessful ? <span className={styles.formStatus}>{t('Changes saved.')}</span> : null}
                                <Button type="submit" leftIcon={Save} loading={processing}>
                                    {t('Save changes')}
                                </Button>
                            </div>
                        </div>
                    </Card>
                </form>
            </div>
        </SettingsShell>
    );
}
