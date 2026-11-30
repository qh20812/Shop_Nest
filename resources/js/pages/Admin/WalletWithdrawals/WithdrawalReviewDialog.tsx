import axios from 'axios';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import FormField from '@/components/ui/form-field';
import { Textarea } from '@/components/ui/textarea';
import type { AdminWithdrawal } from '@/components/wallet/types';
import { withdrawalStatusKeys, withdrawalStatusTones } from '@/components/wallet/wallet-status';
import { formatDate, formatTime, formatVnd } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import styles from '../WalletTopups/WalletTopups.module.css';

interface WithdrawalReviewDialogProps {
    withdrawal: AdminWithdrawal | null;
    onClose: () => void;
    onSuccess: (withdrawal: AdminWithdrawal, statusCounts: Record<string, number>) => void;
}

function readError(error: unknown, fallback: string): string {
    if (axios.isAxiosError(error)) {
        const data = error.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined;

        return data?.errors?.reason?.[0] ?? data?.message ?? fallback;
    }

    return fallback;
}

export function WithdrawalReviewDialog({ withdrawal, onClose, onSuccess }: WithdrawalReviewDialogProps) {
    const { t } = useTranslation();
    const [reason, setReason] = useState('');
    const [rejectOpen, setRejectOpen] = useState(false);
    const [busy, setBusy] = useState<'paid' | 'reject' | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [rejectError, setRejectError] = useState<string | null>(null);

    const actionable = withdrawal?.status === 'pending';

    const handleMarkPaid = async () => {
        if (!withdrawal || busy) {
            return;
        }

        setBusy('paid');
        setError(null);

        try {
            const { data } = await axios.post(`/admin/wallet-withdrawals/${withdrawal.withdrawal_id}/paid`);
            onSuccess(data.withdrawal as AdminWithdrawal, data.statusCounts as Record<string, number>);
            onClose();
        } catch (requestError) {
            setError(readError(requestError, t('Unable to update the withdrawal.')));
        } finally {
            setBusy(null);
        }
    };

    const handleReject = async () => {
        if (!withdrawal || busy) {
            return;
        }

        if (reason.trim() === '') {
            setRejectError(t('Reject reason'));

            return;
        }

        setRejectError(null);
        setBusy('reject');
        setError(null);

        try {
            const { data } = await axios.post(`/admin/wallet-withdrawals/${withdrawal.withdrawal_id}/reject`, {
                reason: reason.trim(),
            });
            onSuccess(data.withdrawal as AdminWithdrawal, data.statusCounts as Record<string, number>);
            onClose();
        } catch (requestError) {
            setError(readError(requestError, t('Unable to update the withdrawal.')));
        } finally {
            setBusy(null);
        }
    };

    return (
        <Dialog
            open={withdrawal !== null}
            onOpenChange={(open) => {
                if (!open) {
                    setRejectOpen(false);
                    setReason('');
                    setError(null);
                    onClose();
                }
            }}
            title={t('Review withdrawal :code', { code: withdrawal?.code ?? '' })}
            size="md"
        >
            {withdrawal && (
                <div className={styles.dialogBody}>
                    {!actionable && <Alert tone="info" description={t('This request is already processed.')} />}
                    {error && <Alert tone="danger" description={error} />}

                    <div>
                        <Badge tone={withdrawalStatusTones[withdrawal.status]}>{t(withdrawalStatusKeys[withdrawal.status])}</Badge>
                    </div>

                    <dl className={styles.dialogSummary}>
                        <div className={styles.dialogRow}>
                            <dt className={styles.dialogLabel}>{t('Seller')}</dt>
                            <dd className={styles.dialogValue}>
                                {withdrawal.user?.username ?? '-'}
                                {withdrawal.user?.email ? ` (${withdrawal.user.email})` : ''}
                            </dd>
                        </div>
                        <div className={styles.dialogRow}>
                            <dt className={styles.dialogLabel}>{t('Amount')}</dt>
                            <dd className={styles.dialogValue}>{formatVnd(withdrawal.amount)}</dd>
                        </div>
                        <div className={styles.dialogRow}>
                            <dt className={styles.dialogLabel}>{t('Bank')}</dt>
                            <dd className={styles.dialogValue}>{withdrawal.bank_name ?? '-'}</dd>
                        </div>
                        <div className={styles.dialogRow}>
                            <dt className={styles.dialogLabel}>{t('Account number')}</dt>
                            <dd className={styles.dialogValue}>{withdrawal.account_number ?? '-'}</dd>
                        </div>
                        <div className={styles.dialogRow}>
                            <dt className={styles.dialogLabel}>{t('Account name')}</dt>
                            <dd className={styles.dialogValue}>{withdrawal.account_name ?? '-'}</dd>
                        </div>
                        <div className={styles.dialogRow}>
                            <dt className={styles.dialogLabel}>{t('Requested at')}</dt>
                            <dd className={styles.dialogValue}>
                                {withdrawal.requested_at
                                    ? `${formatDate(withdrawal.requested_at)} ${formatTime(withdrawal.requested_at)}`
                                    : '-'}
                            </dd>
                        </div>
                        <div className={styles.dialogRow}>
                            <dt className={styles.dialogLabel}>{t('Current balance')}</dt>
                            <dd className={styles.dialogValue}>
                                {withdrawal.wallet_balance !== null ? formatVnd(withdrawal.wallet_balance) : '-'}
                            </dd>
                        </div>
                    </dl>

                    {actionable ? (
                        <div className={styles.dialogActions}>
                            <Button
                                type="button"
                                variant="primary"
                                className={styles.actionButton}
                                loading={busy === 'paid'}
                                onClick={handleMarkPaid}
                            >
                                {t('Mark as paid')}
                            </Button>

                            {!rejectOpen ? (
                                <button
                                    type="button"
                                    className={styles.rejectToggle}
                                    onClick={() => {
                                        setRejectOpen(true);
                                        setRejectError(null);
                                    }}
                                >
                                    {t('Reject this withdrawal')}
                                </button>
                            ) : (
                                <div className={styles.rejectBlock}>
                                    <FormField
                                        label={t('Reject reason')}
                                        htmlFor="wallet-withdrawal-reason"
                                        hint={t('The seller sees this reason and the money returns to their wallet.')}
                                        error={rejectError ?? undefined}
                                    >
                                        <Textarea
                                            id="wallet-withdrawal-reason"
                                            rows={3}
                                            maxLength={500}
                                            value={reason}
                                            onChange={(event) => {
                                                setReason(event.target.value);
                                                setRejectError(null);
                                                setError(null);
                                            }}
                                        />
                                    </FormField>
                                    <div className={styles.rejectActions}>
                                        <Button type="button" variant="destructive" loading={busy === 'reject'} onClick={handleReject}>
                                            {t('Reject')}
                                        </Button>
                                    </div>
                                </div>
                            )}
                        </div>
                    ) : (
                        <div className={styles.dialogActions}>
                            <Button type="button" variant="secondary" className={styles.actionButton} onClick={onClose}>
                                {t('Close')}
                            </Button>
                        </div>
                    )}
                </div>
            )}
        </Dialog>
    );
}

export default WithdrawalReviewDialog;
