import { Head, useForm, usePage } from '@inertiajs/react';
import { Save } from 'lucide-react';
import * as React from 'react';

import { SettingsShell } from '@/components/layout/SettingsShell';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import Combobox from '@/components/ui/combobox';
import { FormField } from '@/components/ui/form-field';
import Input from '@/components/ui/input';
import { useTranslation } from '@/lib/i18n';

import styles from '@/pages/Settings/settings.module.css';

const INSET_VARIANT = 'inset' as const;

interface PageProps extends Record<string, unknown> {
    bank: {
        bank_bin: string | null;
        bank_name: string | null;
        account_number: string | null;
        account_name: string | null;
    };
    bankOptions: Array<{ value: string; label: string; keywords?: string }>;
    legacyBankName?: string | null;
    settingsScope?: 'seller';
    settingsBaseUrl?: string;
}

interface PaymentForm {
    bank_bin: string;
    account_number: string;
    account_name: string;
}

export default function SellerPaymentSettings() {
    const { t } = useTranslation();
    const { bank, bankOptions, legacyBankName, settingsBaseUrl = '/seller/settings' } = usePage<PageProps>().props;

    const { data, setData, put, processing, errors, recentlySuccessful } = useForm<PaymentForm>({
        bank_bin: bank.bank_bin ?? '',
        account_number: bank.account_number ?? '',
        account_name: bank.account_name ?? '',
    });

    const handleSubmit = (event: React.FormEvent) => {
        event.preventDefault();
        put(`${settingsBaseUrl}/payments`, { preserveScroll: true });
    };

    return (
        <SettingsShell
            scope="seller"
            basePath={settingsBaseUrl}
            title={t('Payments')}
            description={t('The bank account used for withdrawal payouts.')}
        >
            <Head title={t('Payment settings')} />

            <div className={styles.stack}>
                <div className={styles.grid}>
                    <Card padding="lg" className={styles.mainCard}>
                        <form onSubmit={handleSubmit} className={styles.formStack}>
                            <h2 className={styles.cardTitle}>{t('Payout account')}</h2>
                            <p className={styles.noteText}>
                                {t('ShopNest sends withdrawals to this account. The withdrawal form uses the same details.')}
                            </p>

                            <div className={styles.formGrid}>
                                <FormField label={t('Bank')} required error={errors.bank_bin}>
                                    <Combobox
                                        value={data.bank_bin}
                                        onChange={(value) => setData('bank_bin', value)}
                                        options={bankOptions}
                                        placeholder={t('Select bank')}
                                        searchPlaceholder={t('Search bank')}
                                        emptyMessage={t('No results')}
                                        invalid={Boolean(errors.bank_bin)}
                                        required
                                    />
                                </FormField>

                                <FormField label={t('Account number')} required error={errors.account_number}>
                                    <Input
                                        value={data.account_number}
                                        onChange={(event) => setData('account_number', event.target.value)}
                                        inputMode="numeric"
                                        autoComplete="off"
                                        invalid={Boolean(errors.account_number)}
                                        required
                                    />
                                </FormField>

                                <FormField label={t('Account name')} required error={errors.account_name}>
                                    <Input
                                        value={data.account_name}
                                        onChange={(event) => setData('account_name', event.target.value)}
                                        autoComplete="name"
                                        invalid={Boolean(errors.account_name)}
                                        required
                                    />
                                </FormField>
                            </div>

                            <div className={styles.formFooter}>
                                {recentlySuccessful ? <span className={styles.formStatus}>{t('Changes saved.')}</span> : null}
                                <Button type="submit" leftIcon={Save} loading={processing}>
                                    {t('Save changes')}
                                </Button>
                            </div>
                        </form>
                    </Card>

                    <Card padding="lg" variant={INSET_VARIANT} className={styles.sideCard}>
                        <h3 className={styles.cardTitle}>{t('Before you save')}</h3>
                        <ul className={styles.tipsList}>
                            {legacyBankName ? <li>{t('Current bank: :bank. Select it again from the list.', { bank: legacyBankName })}</li> : null}
                            <li>{t('Use the account holder name as printed on the bank book.')}</li>
                            <li>{t('Double-check the account number before the first withdrawal.')}</li>
                            <li>{t('Admins transfer manually and confirm each request.')}</li>
                        </ul>
                    </Card>
                </div>
            </div>
        </SettingsShell>
    );
}
