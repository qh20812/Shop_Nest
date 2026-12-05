import axios from 'axios';
import { useEffect, useState, type FormEvent } from 'react';

import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import Combobox from '@/components/ui/combobox';
import FormField from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { formatDate, formatNumber, formatTime, formatVnd } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import type { DefaultBankAccount, EarningTotals, WalletEarning, WalletWithdrawal, WithdrawalLimits } from './types';
import { withdrawalStatusKeys, withdrawalStatusTones } from './wallet-status';

import styles from './wallet.module.css';

interface EarningsPanelProps {
    balance: number;
    walletActive: boolean;
    earnings: WalletEarning[];
    totals: EarningTotals | null;
    withdrawals: WalletWithdrawal[];
    activeWithdrawal: WalletWithdrawal | null;
    limits: WithdrawalLimits;
    defaultBank?: DefaultBankAccount | null;
    bankOptions: Array<{ value: string; label: string; keywords?: string }>;
    onChanged: () => void;
}

function readError(error: unknown, fallback: string): string {
    if (axios.isAxiosError(error)) {
        const data = error.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined;

        return (
            data?.errors?.amount?.[0] ??
            data?.errors?.bank_name?.[0] ??
            data?.errors?.account_number?.[0] ??
            data?.errors?.account_name?.[0] ??
            data?.message ??
            fallback
        );
    }

    return fallback;
}

export function EarningsPanel({
    balance,
    walletActive,
    earnings,
    totals,
    withdrawals,
    activeWithdrawal,
    limits,
    defaultBank,
    bankOptions,
    onChanged,
}: EarningsPanelProps) {
    const { t } = useTranslation();
    const [amountDigits, setAmountDigits] = useState('');
    const [bankBin, setBankBin] = useState('');
    const [accountNumber, setAccountNumber] = useState('');
    const [accountName, setAccountName] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState<'create' | 'cancel' | null>(null);

    const lastWithdrawal = withdrawals.find((withdrawal) => withdrawal.status !== 'cancelled');

    useEffect(() => {
        setBankBin((current) => current || defaultBank?.bank_bin || lastWithdrawal?.bank_bin || '');
        setAccountNumber((current) => current || defaultBank?.account_number || lastWithdrawal?.account_number || '');
        setAccountName((current) => current || defaultBank?.account_name || lastWithdrawal?.account_name || '');
    }, [lastWithdrawal, defaultBank]);

    const selectedBank = bankOptions.find((option) => option.value === bankBin);

    const parsedAmount = amountDigits === '' ? 0 : Number(amountDigits);

    const handleWithdraw = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (busy) {
            return;
        }

        if (!walletActive) {
            setError(t('Contact support to reopen your wallet.'));

            return;
        }

        if (!Number.isFinite(parsedAmount) || parsedAmount < limits.min || parsedAmount > limits.max) {
            setError(t('Withdrawal amount error', { min: formatVnd(limits.min), max: formatVnd(limits.max) }));

            return;
        }

        if (parsedAmount > balance) {
            setError(t('The requested amount exceeds your available balance.'));

            return;
        }

        if (bankBin.trim() === '' || accountNumber.trim() === '' || accountName.trim() === '') {
            setError(t('Enter the bank account details.'));

            return;
        }

        setBusy('create');
        setError(null);

        try {
            await axios.post('/wallet/withdrawals', {
                amount: parsedAmount,
                bank_bin: bankBin,
                bank_name: selectedBank?.label,
                account_number: accountNumber.trim(),
                account_name: accountName.trim(),
            });
            setAmountDigits('');
            onChanged();
        } catch (requestError) {
            setError(readError(requestError, t('Unable to create the withdrawal request.')));
        } finally {
            setBusy(null);
        }
    };

    const handleCancel = async () => {
        if (!activeWithdrawal || busy) {
            return;
        }

        setBusy('cancel');
        setError(null);

        try {
            await axios.post(`/wallet/withdrawals/${activeWithdrawal.withdrawal_id}/cancel`);
            onChanged();
        } catch (requestError) {
            setError(readError(requestError, t('Unable to cancel the withdrawal request.')));
        } finally {
            setBusy(null);
        }
    };

    return (
        <section className={styles.slip} aria-labelledby="wallet-earnings-title">
            <div className={styles.slipHead}>
                <h2 id="wallet-earnings-title" className={styles.slipTitle}>
                    {t('Earnings and withdrawals')}
                </h2>
            </div>

            {totals && (
                <dl className={styles.facts}>
                    <div className={styles.fact}>
                        <dt className={styles.factLabel}>{t('Net earnings')}</dt>
                        <dd className={styles.factValue}>{formatVnd(totals.net - totals.reversed)}</dd>
                    </div>
                    <div className={styles.fact}>
                        <dt className={styles.factLabel}>{t('Platform commission')}</dt>
                        <dd className={styles.factValue}>{formatVnd(totals.commission)}</dd>
                    </div>
                </dl>
            )}

            {error && <Alert tone="danger" description={error} />}

            {activeWithdrawal ? (
                <div className={styles.detailGrid}>
                    <p className={styles.slipNote}>
                        {t('Withdrawal :code is waiting for the admin to send the bank transfer.', {
                            code: activeWithdrawal.code,
                        })}
                    </p>
                    <dl className={styles.bankList}>
                        <div className={styles.bankRow}>
                            <dt className={styles.bankLabel}>{t('Amount')}</dt>
                            <dd className={styles.bankValue}>{formatVnd(activeWithdrawal.amount)}</dd>
                        </div>
                        <div className={styles.bankRow}>
                            <dt className={styles.bankLabel}>{t('Bank')}</dt>
                            <dd className={styles.bankValue}>{activeWithdrawal.bank_name ?? '-'}</dd>
                        </div>
                        <div className={styles.bankRow}>
                            <dt className={styles.bankLabel}>{t('Account number')}</dt>
                            <dd className={styles.bankValue}>{activeWithdrawal.account_number ?? '-'}</dd>
                        </div>
                        <div className={styles.bankRow}>
                            <dt className={styles.bankLabel}>{t('Account name')}</dt>
                            <dd className={styles.bankValue}>{activeWithdrawal.account_name ?? '-'}</dd>
                        </div>
                        <div className={styles.bankRow}>
                            <dt className={styles.bankLabel}>{t('Requested at')}</dt>
                            <dd className={styles.bankValue}>
                                {activeWithdrawal.requested_at
                                    ? `${formatDate(activeWithdrawal.requested_at)} ${formatTime(activeWithdrawal.requested_at)}`
                                    : '-'}
                            </dd>
                        </div>
                    </dl>

                    <Button type="button" variant="secondary" loading={busy === 'cancel'} onClick={handleCancel}>
                        {t('Cancel request')}
                    </Button>
                </div>
            ) : (
                <form className={styles.slipForm} onSubmit={handleWithdraw}>
                    <p className={styles.slipNote}>{t('Withdrawals are paid by bank transfer after an admin review.')}</p>

                    <FormField label={t('Amount')} htmlFor="wallet-withdrawal-amount" hint={t('Available: :amount', { amount: formatVnd(balance) })}>
                        <Input
                            id="wallet-withdrawal-amount"
                            type="text"
                            inputMode="numeric"
                            autoComplete="off"
                            value={amountDigits === '' ? '' : formatNumber(parsedAmount)}
                            onChange={(event) => {
                                setAmountDigits(event.target.value.replace(/\D/g, '').slice(0, 12));
                                setError(null);
                            }}
                            trailing={<span>₫</span>}
                        />
                    </FormField>

                    <FormField label={t('Bank')} htmlFor="wallet-withdrawal-bank">
                        <Combobox
                            id="wallet-withdrawal-bank"
                            value={bankBin}
                            onChange={(value) => {
                                setBankBin(value);
                                setError(null);
                            }}
                            options={bankOptions}
                            placeholder={t('Select bank')}
                            searchPlaceholder={t('Search bank')}
                            emptyMessage={t('No results')}
                            required
                        />
                    </FormField>

                    <FormField label={t('Account number')} htmlFor="wallet-withdrawal-account">
                        <Input
                            id="wallet-withdrawal-account"
                            type="text"
                            autoComplete="off"
                            value={accountNumber}
                            onChange={(event) => setAccountNumber(event.target.value)}
                        />
                    </FormField>

                    <FormField label={t('Account name')} htmlFor="wallet-withdrawal-name">
                        <Input
                            id="wallet-withdrawal-name"
                            type="text"
                            autoComplete="name"
                            value={accountName}
                            onChange={(event) => setAccountName(event.target.value)}
                        />
                    </FormField>

                    <Button type="submit" variant="primary" className={styles.submitButton} loading={busy === 'create'}>
                        {t('Request withdrawal')}
                    </Button>
                </form>
            )}

            <div>
                <h3 className={styles.recentTitle}>{t('Recent withdrawals')}</h3>
                {withdrawals.length === 0 ? (
                    <p className={styles.recentMeta}>{t('No withdrawals yet')}</p>
                ) : (
                    <ul className={styles.recentList}>
                        {withdrawals.map((withdrawal) => (
                            <li key={withdrawal.withdrawal_id} className={styles.recentItem}>
                                <div className={styles.recentTop}>
                                    <span className={styles.recentCode}>{withdrawal.code}</span>
                                    <Badge tone={withdrawalStatusTones[withdrawal.status]}>{t(withdrawalStatusKeys[withdrawal.status])}</Badge>
                                </div>
                                <span className={styles.recentMeta}>{formatVnd(withdrawal.amount)}</span>
                                <span className={styles.recentMeta}>
                                    {formatDate(withdrawal.created_at)} {formatTime(withdrawal.created_at)}
                                </span>
                                {withdrawal.reject_reason && <p className={styles.recentReason}>{withdrawal.reject_reason}</p>}
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {earnings.length > 0 && (
                <div>
                    <h3 className={styles.recentTitle}>{t('Recent earnings')}</h3>
                    <ul className={styles.recentList}>
                        {earnings.map((earning) => (
                            <li key={earning.earning_id} className={styles.recentItem}>
                                <div className={styles.recentTop}>
                                    <span className={styles.recentCode}>{earning.order_number ?? `#${earning.order_id}`}</span>
                                    <Badge tone={earning.status === 'reversed' ? 'danger' : 'success'}>
                                        {earning.status === 'reversed' ? t('Reversed') : t('Available')}
                                    </Badge>
                                </div>
                                <span className={styles.recentMeta}>{formatVnd(earning.net_amount)}</span>
                                <span className={styles.recentMeta}>
                                    {t('Commission')}: {formatVnd(earning.commission_amount)}
                                </span>
                                <span className={styles.recentMeta}>
                                    {formatDate(earning.created_at)} {formatTime(earning.created_at)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}

export default EarningsPanel;
