import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, Clock, Eye, X } from 'lucide-react';
import { useMemo, useState } from 'react';

import { PageHeader } from '@/components/layout/PageHeader';
import WorkspaceLayout from '@/components/layout/WorkspaceLayout';
import ActionDropdown from '@/components/ui/action-dropdown';
import { Button } from '@/components/ui/button';
import ConfirmationModal from '@/components/ui/confirmation-modal';
import DataTable from '@/components/ui/data-table';
import { Dialog } from '@/components/ui/dialog';
import Pagination from '@/components/ui/pagination';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, formatNumber, formatVnd } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import ShopIdentity from './components/ShopIdentity';
import ShopRegister from './components/ShopRegister';
import ShopStatusBadge from './components/ShopStatusBadge';
import styles from './Shops.module.css';
import type { Shop, ShopCollection, ShopMetrics } from './types';

interface PageProps extends Record<string, unknown> {
    shops: ShopCollection & {
        links?: Array<{ url: string | null; label: string; active: boolean }>;
    };
    filters: Record<string, string | number | undefined>;
    metrics?: ShopMetrics;
}

export default function Pending() {
    const { t } = useTranslation();
    const { shops, filters = {}, metrics } = usePage<PageProps>().props;

    const [confirmApprove, setConfirmApprove] = useState<{ open: boolean; shopId: number | null; name: string }>({
        open: false,
        shopId: null,
        name: '',
    });
    const [rejectTarget, setRejectTarget] = useState<{ open: boolean; shopId: number | null; name: string }>({
        open: false,
        shopId: null,
        name: '',
    });
    const [reason, setReason] = useState('');
    const [reasonError, setReasonError] = useState('');

    const columns = useMemo(
        () => [
            {
                key: 'shop',
                header: t('Shop Name'),
                cell: (shop: Shop) => <ShopIdentity shop={shop} />,
            },
            {
                key: 'status',
                header: t('Status'),
                cell: () => <ShopStatusBadge status="pending" />,
            },
            {
                key: 'catalog',
                header: t('Catalog'),
                cell: (shop: Shop) => (
                    <div className={styles.catalog}>
                        <span className={styles.catalogLine}>
                            {formatNumber(shop.products_count ?? 0)} <span className={styles.catalogLabel}>{t('Products')}</span>
                        </span>
                        <span className={styles.catalogLine}>
                            {formatNumber(shop.orders_count ?? 0)} <span className={styles.catalogLabel}>{t('Orders')}</span>
                        </span>
                    </div>
                ),
            },
            {
                key: 'revenue',
                header: t('Revenue'),
                align: 'right' as const,
                cell: (shop: Shop) => <span className={styles.amount}>{formatVnd(Number(shop.total_revenue ?? 0))}</span>,
            },
            {
                key: 'joined',
                header: t('Joined'),
                cell: (shop: Shop) => <span className={styles.numeric}>{formatDate(shop.created_at)}</span>,
            },
            {
                key: 'actions',
                header: t('Actions'),
                cell: (shop: Shop) => (
                    <ActionDropdown
                        actions={[
                            { label: t('View'), icon: Eye, onClick: () => router.get(`/admin/shops/${shop.id}`) },
                            {
                                label: t('Approve'),
                                icon: Check,
                                onClick: () => setConfirmApprove({ open: true, shopId: shop.id, name: shop.name ?? shop.username ?? '' }),
                            },
                            {
                                label: t('Reject'),
                                icon: X,
                                onClick: () => {
                                    setReason('');
                                    setReasonError('');
                                    setRejectTarget({ open: true, shopId: shop.id, name: shop.name ?? shop.username ?? '' });
                                },
                            },
                        ]}
                    />
                ),
            },
        ],
        [t],
    );

    const summaryItems = [
        { key: 'total', value: formatNumber(metrics?.total ?? shops.total ?? 0), label: t('Total Shops') },
        { key: 'pending', value: formatNumber(metrics?.pending ?? shops.total ?? 0), label: t('Pending') },
    ];

    const submitReject = () => {
        if (!rejectTarget.shopId) {
            return;
        }

        if (reason.trim().length < 10) {
            setReasonError(t('Rejection reason must contain at least 10 characters.'));
            return;
        }

        router.post(`/admin/shops/${rejectTarget.shopId}/reject`, { reason: reason.trim() }, { preserveScroll: true });
        setRejectTarget({ open: false, shopId: null, name: '' });
    };

    const total = shops.total ?? 0;
    const rangeLabel = total > 0 ? `${formatNumber(shops.from ?? 0)}-${formatNumber(shops.to ?? 0)} / ${formatNumber(total)}` : formatNumber(0);

    return (
        <WorkspaceLayout>
            <Head title={t('Pending Shops')} />

            <div className={styles.page}>
                <PageHeader
                    breadcrumbs={[
                        { label: t('Dashboard'), href: '/admin/dashboard' },
                        { label: t('Shops'), href: '/admin/shops' },
                        { label: t('Pending'), current: true },
                    ]}
                    title={t('Pending Shops')}
                    count={formatNumber(total)}
                    actions={
                        <Button asChild variant="secondary" size="sm">
                            <Link href="/admin/shops">{t('Back to Shops')}</Link>
                        </Button>
                    }
                />

                <ShopRegister items={summaryItems} columns={2} ariaLabel={t('Shop Summary')} />

                <div className={styles.table}>
                    <DataTable
                        columns={columns}
                        data={shops.data}
                        headerTitle={t('Pending Shop List')}
                        headerIcon={Clock}
                        headerMeta={rangeLabel}
                        emptyMessage={t('No pending shops')}
                    />
                </div>

                <Pagination links={shops.links ?? []} filters={filters} />

                <ConfirmationModal
                    isOpen={confirmApprove.open}
                    onClose={() => setConfirmApprove({ open: false, shopId: null, name: '' })}
                    onConfirm={() => {
                        if (confirmApprove.shopId) {
                            router.post(`/admin/shops/${confirmApprove.shopId}/approve`, {}, { preserveScroll: true });
                        }
                    }}
                    title={t('Approve this shop?')}
                    message={`${confirmApprove.name} ${t('will become active and visible to customers.')}`}
                />

                <Dialog
                    open={rejectTarget.open}
                    onOpenChange={(open) => {
                        if (!open) {
                            setRejectTarget({ open: false, shopId: null, name: '' });
                        }
                    }}
                    title={t('Reject this shop?')}
                    size="md"
                    footer={
                        <>
                            <Button type="button" variant="secondary" onClick={() => setRejectTarget({ open: false, shopId: null, name: '' })}>
                                {t('Cancel')}
                            </Button>
                            <Button type="button" variant="primary" onClick={submitReject}>
                                {t('Confirm')}
                            </Button>
                        </>
                    }
                >
                    <div className={styles.dialogField}>
                        <label className={styles.dialogLabel} htmlFor="pending-shop-reason">
                            {t('Reason')}
                        </label>
                        <Textarea
                            id="pending-shop-reason"
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            placeholder={t('Provide a reason (min 10 characters).')}
                        />
                    </div>
                    {reasonError && <p className={styles.formError}>{reasonError}</p>}
                </Dialog>
            </div>
        </WorkspaceLayout>
    );
}
