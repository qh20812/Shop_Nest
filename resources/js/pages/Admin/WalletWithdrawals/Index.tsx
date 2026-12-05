import { Head, Link, router, usePage } from '@inertiajs/react';
import { Search, Wallet } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

import adminStyles from '@/components/admin/admin.module.css';
import { PageHeader } from '@/components/layout/PageHeader';
import WorkspaceLayout from '@/components/layout/WorkspaceLayout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import DataTable from '@/components/ui/data-table';
import FormField from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import Pagination from '@/components/ui/pagination';
import { Select } from '@/components/ui/select';
import { LiveStatus } from '@/components/wallet/LiveStatus';
import type { AdminFilters, AdminWithdrawal, AdminWithdrawalQueueState, Paginated } from '@/components/wallet/types';
import { withdrawalStatusKeys, withdrawalStatusTones } from '@/components/wallet/wallet-status';
import { useAdminWithdrawalQueue } from '@/hooks/useAdminWithdrawalQueue';
import { cx } from '@/lib/cx';
import { formatDate, formatNumber, formatTime, formatVnd } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import { WithdrawalReviewDialog } from './WithdrawalReviewDialog';

import styles from '../WalletTopups/WalletTopups.module.css';

type PageProps = {
    withdrawals: Paginated<AdminWithdrawal>;
    filters: AdminFilters;
    statusOptions: Record<string, string>;
    statusCounts: Record<string, number>;
    server_time: string;
} & Record<string, unknown>;

const RAIL_STATUSES = ['pending', 'paid', 'rejected', 'cancelled'] as const;

export default function Index() {
    const { t } = useTranslation();
    const { withdrawals, filters, statusOptions, statusCounts, server_time: serverTime } = usePage<PageProps>().props;

    const initial = useMemo<AdminWithdrawalQueueState>(
        () => ({ withdrawals, statusCounts, filters, server_time: serverTime }),
        [withdrawals, statusCounts, filters, serverTime],
    );

    const queue = useAdminWithdrawalQueue(initial);

    const [status, setStatus] = useState(filters.status);
    const [code, setCode] = useState(filters.code);
    const [selected, setSelected] = useState<AdminWithdrawal | null>(null);

    useEffect(() => {
        setStatus(filters.status);
        setCode(filters.code);
    }, [filters.status, filters.code]);

    const visit = (nextStatus: string, nextCode: string) => {
        router.get(
            '/admin/wallet-withdrawals',
            {
                status: nextStatus || undefined,
                code: nextCode || undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const hasFilters = Boolean(filters.code) || filters.status !== 'pending';
    const rangeLabel =
        queue.withdrawals.total > 0
            ? `${formatNumber(queue.withdrawals.from ?? 0)}-${formatNumber(queue.withdrawals.to ?? 0)} / ${formatNumber(queue.withdrawals.total)}`
            : formatNumber(0);

    const columns = [
        {
            key: 'seller',
            header: t('Seller'),
            cell: (withdrawal: AdminWithdrawal) => (
                <div className={styles.userCell}>
                    <span className={styles.userName}>{withdrawal.user?.username ?? '-'}</span>
                    {withdrawal.user?.email && <span className={styles.userEmail}>{withdrawal.user.email}</span>}
                </div>
            ),
        },
        {
            key: 'code',
            header: t('Code'),
            cell: (withdrawal: AdminWithdrawal) => <span className={styles.code}>{withdrawal.code}</span>,
        },
        {
            key: 'amount',
            header: t('Amount'),
            align: 'right' as const,
            cell: (withdrawal: AdminWithdrawal) => <span className={styles.amount}>{formatVnd(withdrawal.amount)}</span>,
        },
        {
            key: 'bank',
            header: t('Bank account'),
            className: styles.hideSm,
            cell: (withdrawal: AdminWithdrawal) => (
                <div className={styles.amountCell}>
                    <span className={styles.amount}>{withdrawal.bank_name ?? '-'}</span>
                    <span className={styles.delta}>{withdrawal.account_number ?? '-'}</span>
                </div>
            ),
        },
        {
            key: 'status',
            header: t('Status'),
            cell: (withdrawal: AdminWithdrawal) => (
                <Badge tone={withdrawalStatusTones[withdrawal.status]}>{t(withdrawalStatusKeys[withdrawal.status])}</Badge>
            ),
        },
        {
            key: 'requested',
            header: t('Requested at'),
            className: styles.hideSm,
            cell: (withdrawal: AdminWithdrawal) => (
                <span className={styles.muted}>
                    {withdrawal.requested_at ? `${formatDate(withdrawal.requested_at)} ${formatTime(withdrawal.requested_at)}` : '-'}
                </span>
            ),
        },
        {
            key: 'actions',
            header: t('Actions'),
            cell: (withdrawal: AdminWithdrawal) => (
                <Button type="button" variant="secondary" size="sm" onClick={() => setSelected(withdrawal)}>
                    {withdrawal.status === 'pending' ? t('Review') : t('View')}
                </Button>
            ),
        },
    ];

    return (
        <WorkspaceLayout>
            <Head title={t('Review withdrawals')} />

            <div className={adminStyles.stack}>
                <PageHeader
                    breadcrumbs={[
                        { label: t('Dashboard'), href: '/admin/dashboard' },
                        { label: t('Review withdrawals'), current: true },
                    ]}
                    title={t('Review withdrawals')}
                    description={t('Send seller payouts and keep the wallet ledger in sync.')}
                    count={formatNumber(queue.withdrawals.total)}
                    actions={
                        <div className={styles.headerActions}>
                            <Button asChild variant="secondary" size="sm">
                                <Link href="/admin/wallet-topups">{t('Review top-ups')}</Link>
                            </Button>
                            <LiveStatus
                                lastUpdatedAt={queue.lastUpdatedAt}
                                refreshing={queue.refreshing}
                                failed={queue.failed}
                                onRefresh={queue.refresh}
                            />
                        </div>
                    }
                />

                <dl className={styles.rail}>
                    {RAIL_STATUSES.map((key) => (
                        <div key={key} className={styles.railItem}>
                            <dt className={styles.railLabel}>{t(withdrawalStatusKeys[key])}</dt>
                            <dd className={styles.railValue}>{formatNumber(queue.statusCounts[key] ?? 0)}</dd>
                        </div>
                    ))}
                </dl>

                <form
                    className={cx(styles.filters, 'sn-glass-surface')}
                    aria-label={t('Filter')}
                    onSubmit={(event) => {
                        event.preventDefault();
                        visit(status, code.trim());
                    }}
                >
                    <FormField label={t('Status')} htmlFor="wallet-withdrawal-status-filter">
                        <Select
                            id="wallet-withdrawal-status-filter"
                            value={status}
                            onChange={(event) => setStatus(event.target.value)}
                            surface="glass"
                        >
                            {Object.entries(statusOptions).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {t(label)}
                                </option>
                            ))}
                        </Select>
                    </FormField>

                    <FormField label={t('Code')} htmlFor="wallet-withdrawal-code-filter">
                        <Input
                            id="wallet-withdrawal-code-filter"
                            type="search"
                            value={code}
                            maxLength={6}
                            onChange={(event) => setCode(event.target.value.toUpperCase())}
                            placeholder={t('Search by withdrawal code...')}
                            leadingIcon={Search}
                            surface="glass"
                        />
                    </FormField>

                    <div className={styles.filterActions}>
                        <Button type="submit" variant="primary" leftIcon={Search}>
                            {t('Filter')}
                        </Button>
                        {hasFilters && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => {
                                    setStatus('pending');
                                    setCode('');
                                    visit('pending', '');
                                }}
                            >
                                {t('Clear filters')}
                            </Button>
                        )}
                    </div>
                </form>

                <DataTable
                    columns={columns}
                    data={queue.withdrawals.data}
                    headerTitle={t('Withdrawal requests')}
                    headerIcon={Wallet}
                    headerMeta={rangeLabel}
                    rowClassName={(withdrawal) => (queue.newIds.includes(withdrawal.withdrawal_id) ? styles.newRow : undefined)}
                    emptyMessage={
                        !filters.code && filters.status === 'pending' ? t('No withdrawals to review') : t('No withdrawals match the filters.')
                    }
                />

                {queue.withdrawals.last_page > 1 && (
                    <Pagination links={queue.withdrawals.links} filters={{ status: filters.status, code: filters.code }} />
                )}
            </div>

            <WithdrawalReviewDialog
                withdrawal={selected}
                onClose={() => setSelected(null)}
                onSuccess={(reviewed, counts) => {
                    queue.applyReviewed(reviewed, counts);
                    void queue.refresh();
                }}
            />
        </WorkspaceLayout>
    );
}
