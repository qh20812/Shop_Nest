import { Head, useForm, usePage } from '@inertiajs/react';
import { KeyRound, ShieldCheck } from 'lucide-react';
import * as React from 'react';

import { SettingsShell } from '@/components/layout/SettingsShell';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { FormField } from '@/components/ui/form-field';
import Input from '@/components/ui/input';
import { PasswordStrength } from '@/components/ui/password-strength';
import { useTranslation } from '@/lib/i18n';

import type { SettingsScope } from './SettingsTabs';
import styles from './settings.module.css';

interface PasswordForm {
    current_password: string;
    password: string;
    password_confirmation: string;
}

interface PageProps extends Record<string, unknown> {
    settingsScope?: SettingsScope;
    settingsBaseUrl?: string;
}

const INSET_VARIANT = 'inset' as const;

export default function SettingsPassword() {
    const { t } = useTranslation();
    const { settingsScope = 'account', settingsBaseUrl = '/settings' } = usePage<PageProps>().props;

    const { data, setData, put, processing, errors, reset, recentlySuccessful } = useForm<PasswordForm>({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const handleSubmit = (event: React.FormEvent) => {
        event.preventDefault();
        put(`${settingsBaseUrl}/password`, {
            preserveScroll: true,
            onSuccess: () => {
                reset();
            },
        });
    };

    const isValid = Boolean(data.current_password && data.password && data.password_confirmation);

    return (
        <SettingsShell
            scope={settingsScope}
            basePath={settingsBaseUrl}
            title={t('Password')}
            description={t('Change your password regularly to protect your account and orders.')}
        >
            <Head title={t('Password settings')} />

            <div className={styles.stack}>
                <div className={styles.grid}>
                    <Card padding="lg" className={styles.mainCard}>
                        <form onSubmit={handleSubmit} className={styles.formStack}>
                            <div className={styles.cardHead}>
                                <KeyRound aria-hidden="true" className={styles.iconAccent} />
                                <h2 className={styles.cardTitle}>{t('Update password')}</h2>
                            </div>

                            <FormField label={t('Current password')} required error={errors.current_password}>
                                <Input
                                    type="password"
                                    value={data.current_password}
                                    onChange={(event) => setData('current_password', event.target.value)}
                                    autoComplete="current-password"
                                    invalid={Boolean(errors.current_password)}
                                    required
                                />
                            </FormField>

                            <FormField label={t('New password')} required error={errors.password}>
                                <Input
                                    type="password"
                                    value={data.password}
                                    onChange={(event) => setData('password', event.target.value)}
                                    autoComplete="new-password"
                                    invalid={Boolean(errors.password)}
                                    required
                                />
                            </FormField>

                            <PasswordStrength value={data.password} />

                            <FormField label={t('Confirm password')} required error={errors.password_confirmation}>
                                <Input
                                    type="password"
                                    value={data.password_confirmation}
                                    onChange={(event) => setData('password_confirmation', event.target.value)}
                                    autoComplete="new-password"
                                    invalid={Boolean(errors.password_confirmation)}
                                    required
                                />
                            </FormField>

                            <div className={styles.formFooter}>
                                {recentlySuccessful ? <span className={styles.formStatus}>{t('Password updated.')}</span> : null}
                                <Button type="submit" loading={processing} disabled={!isValid}>
                                    {t('Update password')}
                                </Button>
                            </div>
                        </form>
                    </Card>

                    <Card padding="lg" variant={INSET_VARIANT} className={styles.sideCard}>
                        <div className={styles.cardHeadPlain}>
                            <ShieldCheck aria-hidden="true" className={styles.iconSuccess} />
                            <h2 className={styles.cardTitle}>{t('Password standards')}</h2>
                        </div>
                        <ul className={styles.tipsList}>
                            <li>{t('At least 8 characters.')}</li>
                            <li>{t('Must not match the current password.')}</li>
                            <li>{t('Use uppercase letters, numbers and special characters.')}</li>
                            <li>{t('Do not reuse an email or social password.')}</li>
                        </ul>
                    </Card>
                </div>
            </div>
        </SettingsShell>
    );
}
