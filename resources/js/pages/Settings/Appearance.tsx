import { Head, usePage } from '@inertiajs/react';
import { Monitor, Moon, Sun } from 'lucide-react';

import { SettingsShell } from '@/components/layout/SettingsShell';
import { Card } from '@/components/ui/card';
import { RadioCard } from '@/components/ui/radio-card';
import { useTheme, type Theme } from '@/hooks/useTheme';
import { useTranslation } from '@/lib/i18n';

import type { SettingsScope } from './SettingsTabs';
import styles from './settings.module.css';

const INSET_VARIANT = 'inset' as const;

interface PageProps extends Record<string, unknown> {
    settingsScope?: SettingsScope;
    settingsBaseUrl?: string;
}

export default function SettingsAppearance() {
    const { t } = useTranslation();
    const { settingsScope = 'account', settingsBaseUrl = '/settings' } = usePage<PageProps>().props;
    const { theme, resolvedTheme, changeTheme } = useTheme();

    const themeOptions: Array<{ value: Theme; label: string; description: string; icon: typeof Sun }> = [
        {
            value: 'light',
            label: t('Light'),
            description: t('Warm paper background for bright rooms.'),
            icon: Sun,
        },
        {
            value: 'dark',
            label: t('Dark'),
            description: t('Reduces glare when working at night.'),
            icon: Moon,
        },
        {
            value: 'system',
            label: t('System'),
            description: t('Follows the light or dark setting of this device.'),
            icon: Monitor,
        },
    ];

    return (
        <SettingsShell
            scope={settingsScope}
            basePath={settingsBaseUrl}
            title={t('Appearance')}
            description={t('Choose how ShopNest looks on your device.')}
        >
            <Head title={t('Appearance settings')} />

            <div className={styles.stack}>
                <div className={styles.grid}>
                    <Card padding="lg" className={styles.mainCard}>
                        <h2 className={styles.cardTitle}>{t('Theme')}</h2>
                        <div className={styles.themeList} role="radiogroup" aria-label={t('Choose a theme')}>
                            {themeOptions.map((option) => {
                                const Icon = option.icon;

                                return (
                                    <RadioCard
                                        key={option.value}
                                        name="theme"
                                        value={option.value}
                                        checked={theme === option.value}
                                        onChange={() => changeTheme(option.value)}
                                        title={
                                            <span className={styles.cardHeadPlain}>
                                                <Icon aria-hidden="true" className={styles.iconAccent} />
                                                {option.label}
                                            </span>
                                        }
                                        description={option.description}
                                    />
                                );
                            })}
                        </div>
                    </Card>

                    <div className={styles.sideCard}>
                        <Card padding="lg" className={styles.cardStack}>
                            <h3 className={styles.cardTitle}>{t('Preview')}</h3>
                            <div className={styles.previewGrid}>
                                {themeOptions.map((option) => (
                                    <div
                                        key={option.value}
                                        className={styles.previewPanel}
                                        data-theme={option.value === 'system' ? resolvedTheme : option.value}
                                    >
                                        <div className={styles.previewHeader}>
                                            <span className={styles.previewLabel}>{option.label}</span>
                                        </div>
                                        <div className={styles.previewSurface}>
                                            <span className={styles.previewText}>{t('Sample product')}</span>
                                            <span className={styles.previewMuted}>{t('Short product description')}</span>
                                            <span className={styles.previewCta}>{t('Cart')}</span>
                                        </div>
                                    </div>
                                ))}
                            </div>
                            <p className={styles.previewCaption}>{t('Palette colors match each theme.')}</p>
                        </Card>

                        <Card padding="lg" variant={INSET_VARIANT} className={styles.sideCard}>
                            <h3 className={styles.cardTitle}>{t('Notes')}</h3>
                            <p className={styles.noteText}>{t('The choice is saved in this browser. Other devices can use their own theme.')}</p>
                        </Card>
                    </div>
                </div>
            </div>
        </SettingsShell>
    );
}
