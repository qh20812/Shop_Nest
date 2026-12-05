import { Head, useForm, usePage } from '@inertiajs/react';
import { Save } from 'lucide-react';
import * as React from 'react';

import { ConfirmDialog } from '@/components/feedback/ConfirmDialog';
import { SettingsShell } from '@/components/layout/SettingsShell';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { FormField } from '@/components/ui/form-field';
import Input from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { useTranslation } from '@/lib/i18n';

import styles from '@/pages/Settings/settings.module.css';

interface ProviderRow {
    key: string;
    label: string;
    enabled: boolean;
    tracking_url: string;
}

interface PageProps extends Record<string, unknown> {
    values: {
        commission_rate: number;
        vietqr: {
            bank_bin: string;
            bank_name: string;
            account_no: string;
            account_name: string;
        };
        topup: { min_amount: number; max_amount: number };
        withdrawal: { min_amount: number; max_amount: number };
        contact: { email: string; phone: string; address: string };
    };
    providers: ProviderRow[];
    shopsCount: number;
    settingsBaseUrl?: string;
}

type SystemForm = {
    commission_rate: string;
    vietqr: {
        bank_bin: string;
        bank_name: string;
        account_no: string;
        account_name: string;
    };
    topup: { min_amount: string; max_amount: string };
    withdrawal: { min_amount: string; max_amount: string };
    contact: { email: string; phone: string; address: string };
    providers: Record<string, { enabled: boolean; tracking_url: string }>;
};

export default function AdminSystemSettings() {
    const { t } = useTranslation();
    const { values, providers, shopsCount, settingsBaseUrl = '/admin/settings' } = usePage<PageProps>().props;
    const [confirmOpen, setConfirmOpen] = React.useState(false);

    const providerValues = Object.fromEntries(
        providers.map((provider) => [provider.key, { enabled: provider.enabled, tracking_url: provider.tracking_url }]),
    );

    const form = useForm<SystemForm>({
        commission_rate: String(values.commission_rate),
        vietqr: { ...values.vietqr },
        topup: {
            min_amount: String(values.topup.min_amount),
            max_amount: String(values.topup.max_amount),
        },
        withdrawal: {
            min_amount: String(values.withdrawal.min_amount),
            max_amount: String(values.withdrawal.max_amount),
        },
        contact: { ...values.contact },
        providers: providerValues,
    });

    const commissionChanged = Number(form.data.commission_rate) !== values.commission_rate;

    const save = () => {
        form.put(`${settingsBaseUrl}/system`, {
            preserveScroll: true,
            onSuccess: () => setConfirmOpen(false),
        });
    };

    const handleSubmit = (event: React.FormEvent) => {
        event.preventDefault();

        if (commissionChanged) {
            setConfirmOpen(true);

            return;
        }

        save();
    };

    const setProvider = (key: string, patch: Partial<{ enabled: boolean; tracking_url: string }>) => {
        form.setData('providers', {
            ...form.data.providers,
            [key]: { ...form.data.providers[key], ...patch },
        });
    };

    return (
        <SettingsShell
            scope="admin"
            basePath={settingsBaseUrl}
            title={t('System')}
            description={t('Platform commission, wallet limits, shipping carriers and storefront contact details.')}
        >
            <Head title={t('System settings')} />

            <form onSubmit={handleSubmit}>
                <Card padding="lg">
                    <div className={styles.systemForm}>
                        <section className={styles.systemSection} aria-labelledby="settings-commission">
                            <div className={styles.sectionHead}>
                                <h2 id="settings-commission" className={styles.cardTitle}>
                                    {t('Commission')}
                                </h2>
                                <p className={styles.sectionHint}>
                                    {t('Changing this rate rewrites the commission rate of all shops. Delivered orders already keep their snapshot.')}
                                </p>
                            </div>

                            <FormField
                                label={t('Default commission rate')}
                                required
                                error={form.errors.commission_rate}
                                hint={t('Applies to every shop, including shops with their own rate.')}
                            >
                                <Input
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    value={form.data.commission_rate}
                                    onChange={(event) => form.setData('commission_rate', event.target.value)}
                                    trailing={<span>%</span>}
                                    invalid={Boolean(form.errors.commission_rate)}
                                />
                            </FormField>
                        </section>

                        <section className={styles.systemSection} aria-labelledby="settings-wallet">
                            <div className={styles.sectionHead}>
                                <h2 id="settings-wallet" className={styles.cardTitle}>
                                    {t('Payments & wallet')}
                                </h2>
                                <p className={styles.sectionHint}>
                                    {t('Bank account for wallet deposits and the amount limits for deposits and withdrawals.')}
                                </p>
                            </div>

                            <div className={styles.formGrid}>
                                <FormField label={t('Bank BIN')} error={form.errors['vietqr.bank_bin']}>
                                    <Input
                                        value={form.data.vietqr.bank_bin}
                                        onChange={(event) => form.setData('vietqr', { ...form.data.vietqr, bank_bin: event.target.value })}
                                    />
                                </FormField>
                                <FormField label={t('Bank name')} error={form.errors['vietqr.bank_name']}>
                                    <Input
                                        value={form.data.vietqr.bank_name}
                                        onChange={(event) => form.setData('vietqr', { ...form.data.vietqr, bank_name: event.target.value })}
                                    />
                                </FormField>
                                <FormField label={t('Account number')} error={form.errors['vietqr.account_no']}>
                                    <Input
                                        value={form.data.vietqr.account_no}
                                        onChange={(event) => form.setData('vietqr', { ...form.data.vietqr, account_no: event.target.value })}
                                    />
                                </FormField>
                                <FormField label={t('Account name')} error={form.errors['vietqr.account_name']}>
                                    <Input
                                        value={form.data.vietqr.account_name}
                                        onChange={(event) => form.setData('vietqr', { ...form.data.vietqr, account_name: event.target.value })}
                                    />
                                </FormField>
                            </div>

                            <div className={styles.formGrid}>
                                <FormField label={t('Minimum top-up')} error={form.errors['topup.min_amount']}>
                                    <Input
                                        type="number"
                                        min="0"
                                        value={form.data.topup.min_amount}
                                        onChange={(event) => form.setData('topup', { ...form.data.topup, min_amount: event.target.value })}
                                    />
                                </FormField>
                                <FormField label={t('Maximum top-up')} error={form.errors['topup.max_amount']}>
                                    <Input
                                        type="number"
                                        min="0"
                                        value={form.data.topup.max_amount}
                                        onChange={(event) => form.setData('topup', { ...form.data.topup, max_amount: event.target.value })}
                                    />
                                </FormField>
                                <FormField label={t('Minimum withdrawal')} error={form.errors['withdrawal.min_amount']}>
                                    <Input
                                        type="number"
                                        min="0"
                                        value={form.data.withdrawal.min_amount}
                                        onChange={(event) => form.setData('withdrawal', { ...form.data.withdrawal, min_amount: event.target.value })}
                                    />
                                </FormField>
                                <FormField label={t('Maximum withdrawal')} error={form.errors['withdrawal.max_amount']}>
                                    <Input
                                        type="number"
                                        min="0"
                                        value={form.data.withdrawal.max_amount}
                                        onChange={(event) => form.setData('withdrawal', { ...form.data.withdrawal, max_amount: event.target.value })}
                                    />
                                </FormField>
                            </div>
                        </section>

                        <section className={styles.systemSection} aria-labelledby="settings-shipping">
                            <div className={styles.sectionHead}>
                                <h2 id="settings-shipping" className={styles.cardTitle}>
                                    {t('Shipping')}
                                </h2>
                                <p className={styles.sectionHint}>
                                    {t('Turn carriers on or off and set the URL template for parcel lookups. Use {code} for the parcel code.')}
                                </p>
                            </div>

                            {form.errors.providers ? <p className={styles.avatarError}>{form.errors.providers}</p> : null}

                            <div className={styles.providerList}>
                                {providers.map((provider) => (
                                    <div key={provider.key} className={styles.providerRow}>
                                        <Switch
                                            checked={form.data.providers[provider.key]?.enabled ?? false}
                                            onCheckedChange={(checked) => setProvider(provider.key, { enabled: checked })}
                                            label={provider.label}
                                            description={t('Available for new handovers.')}
                                        />
                                        <FormField
                                            label={t('Tracking URL')}
                                            error={form.errors[`providers.${provider.key}.tracking_url`]}
                                            className={styles.providerUrl}
                                        >
                                            <Input
                                                value={form.data.providers[provider.key]?.tracking_url ?? ''}
                                                onChange={(event) => setProvider(provider.key, { tracking_url: event.target.value })}
                                                placeholder="https://carrier.example/track/{code}"
                                            />
                                        </FormField>
                                    </div>
                                ))}
                            </div>
                        </section>

                        <section className={styles.systemSection} aria-labelledby="settings-contact">
                            <div className={styles.sectionHead}>
                                <h2 id="settings-contact" className={styles.cardTitle}>
                                    {t('Contact & support')}
                                </h2>
                                <p className={styles.sectionHint}>{t('Shown in the storefront footer, the sign-in panel and the contact page.')}</p>
                            </div>

                            <div className={styles.formGrid}>
                                <FormField label={t('Support email')} error={form.errors['contact.email']}>
                                    <Input
                                        type="email"
                                        value={form.data.contact.email}
                                        onChange={(event) => form.setData('contact', { ...form.data.contact, email: event.target.value })}
                                    />
                                </FormField>
                                <FormField label={t('Support phone')} error={form.errors['contact.phone']}>
                                    <Input
                                        value={form.data.contact.phone}
                                        onChange={(event) => form.setData('contact', { ...form.data.contact, phone: event.target.value })}
                                    />
                                </FormField>
                                <FormField label={t('Address')} error={form.errors['contact.address']} className={styles.formGridFull}>
                                    <Input
                                        value={form.data.contact.address}
                                        onChange={(event) => form.setData('contact', { ...form.data.contact, address: event.target.value })}
                                    />
                                </FormField>
                            </div>
                        </section>

                        <div className={styles.formFooter}>
                            <Button type="submit" leftIcon={Save} loading={form.processing}>
                                {t('Save changes')}
                            </Button>
                        </div>
                    </div>
                </Card>
            </form>

            <ConfirmDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                tone="warning"
                title={t('Apply the new commission rate?')}
                description={t(
                    'This rewrites the commission rate of all :count shops, including shops with their own rate. Delivered orders keep their recorded rate.',
                    {
                        count: shopsCount,
                    },
                )}
                confirmLabel={t('Apply to all shops')}
                cancelLabel={t('Cancel')}
                loading={form.processing}
                onConfirm={save}
            />
        </SettingsShell>
    );
}
