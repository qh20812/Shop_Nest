import { Head, Link, router, usePage } from '@inertiajs/react';
import { BarChart3, Check, Clock, Eye, PauseCircle, RotateCcw, Search, Store, X } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';

import { PageHeader } from '@/components/layout/PageHeader';
import WorkspaceLayout from '@/components/layout/WorkspaceLayout';
import ActionDropdown from '@/components/ui/action-dropdown';
import { Button } from '@/components/ui/button';
import ConfirmationModal from '@/components/ui/confirmation-modal';
import DataTable from '@/components/ui/data-table';
import { Dialog } from '@/components/ui/dialog';
import FormField from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import Pagination from '@/components/ui/pagination';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { cx } from '@/lib/cx';
import { formatDate, formatNumber, formatVnd } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import ShopIdentity from './components/ShopIdentity';
import ShopRegister from './components/ShopRegister';
import ShopStatusBadge from './components/ShopStatusBadge';
import { getShopName } from './shop-utils';
import styles from './Shops.module.css';
import type { ShopFilters as FilterParams, Shop, ShopCollection, ShopMetrics } from './types';

interface PageProps extends Record<string, unknown> {
    shops: ShopCollection & {
        links?: Array<{ url: string | null; label: string; active: boolean }>;
    };
    filters: FilterParams;
    metrics?: ShopMetrics;
}

type ShopAction = 'approve' | 'reject' | 'suspend' | 'reactivate';

type ReasonMode = 'reject' | 'suspend' | 'bulkReject';

const formatRelative = (input?: string | null, fallback = '-') => {
    if (!input) {
        return fallback;
    }

    const parsed = new Date(input);
    if (Number.isNaN(parsed.getTime())) {
        return fallback;
    }

    const diffMs = Date.now() - parsed.getTime();
    const diffHours = Math.floor(diffMs / (1000 * 60 * 60));

    if (diffHours < 1) {
        return '< 1h';
    }

    if (diffHours < 24) {
        return `${diffHours}h`;
    }

    const diffDays = Math.floor(diffHours / 24);
    if (diffDays < 7) {
        return `${diffDays}d`;
    }

    return formatDate(parsed);
};

export default function Index() {
    const { t } = useTranslation();
    const { shops, filters = {}, metrics } = usePage<PageProps>().props;

    const [localFilters, setLocalFilters] = useState<FilterParams>(filters);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [confirm, setConfirm] = useState<{ open: boolean; title: string; message: string; run: () => void }>({
        open: false,
        title: '',
        message: '',
        run: () => {},
    });
    const [reasonDialog, setReasonDialog] = useState<{ open: boolean; mode: ReasonMode; shopId: number | null; title: string }>({
        open: false,
        mode: 'reject',
        shopId: null,
        title: '',
    });
    const [reason, setReason] = useState('');
    const [duration, setDuration] = useState('7');
    const [reasonError, setReasonError] = useState('');

    useEffect(() => {
        setLocalFilters(filters);
        setSelectedIds([]);
    }, [filters]);

    const handleShopAction = useCallback(
        (shop: Shop, action: ShopAction) => {
            const routes: Record<ShopAction, string> = {
                approve: `/admin/shops/${shop.id}/approve`,
                reject: `/admin/shops/${shop.id}/reject`,
                suspend: `/admin/shops/${shop.id}/suspend`,
                reactivate: `/admin/shops/${shop.id}/reactivate`,
            };

            if (action === 'reject') {
                setReason('');
                setReasonError('');
                setReasonDialog({ open: true, mode: 'reject', shopId: shop.id, title: t('Reject this shop?') });
                return;
            }

            if (action === 'suspend') {
                setReason('');
                setReasonError('');
                setDuration('7');
                setReasonDialog({ open: true, mode: 'suspend', shopId: shop.id, title: t('Suspend this shop?') });
                return;
            }

            const labels: Record<'approve' | 'reactivate', { title: string; message: string }> = {
                approve: { title: t('Approve this shop?'), message: t('The shop will become active and visible to customers.') },
                reactivate: { title: t('Reactivate this shop?'), message: t('The shop will be able to sell again.') },
            };

            setConfirm({
                open: true,
                ...labels[action],
                run: () => router.post(routes[action], {}, { preserveScroll: true }),
            });
        },
        [t],
    );

    const handleFilterChange = (key: keyof FilterParams, value: string | number | undefined) => {
        setLocalFilters((previous) => ({ ...previous, [key]: value }));
    };

    const handleApplyFilters = () => {
        const payload = Object.fromEntries(
            Object.entries(localFilters || {}).filter(([, value]) => value !== undefined && value !== null && value !== ''),
        ) as Record<string, string | number | boolean>;

        router.get('/admin/shops', payload, { preserveState: true });
    };

    const handleResetFilters = () => {
        setLocalFilters({});
        setSelectedIds([]);
        router.get('/admin/shops', {}, { preserveState: true });
    };

    const pageIds = shops.data.map((shop) => shop.id);
    const allSelected = pageIds.length > 0 && pageIds.every((id) => selectedIds.includes(id));

    const toggleShop = (id: number, checked: boolean) => {
        setSelectedIds((previous) => (checked ? [...new Set([...previous, id])] : previous.filter((value) => value !== id)));
    };

    const toggleAll = (checked: boolean) => {
        setSelectedIds((previous) => {
            if (checked) {
                return [...new Set([...previous, ...pageIds])];
            }

            return previous.filter((id) => !pageIds.includes(id));
        });
    };

    const openBulkApprove = () => {
        setConfirm({
            open: true,
            title: t('Approve selected shops?'),
            message: `${selectedIds.length} ${t('shops will become active.')}`,
            run: () =>
                router.post('/admin/shops/bulk-approve', { shop_ids: selectedIds }, { preserveScroll: true, onSuccess: () => setSelectedIds([]) }),
        });
    };

    const openBulkReject = () => {
        setReason('');
        setReasonError('');
        setReasonDialog({ open: true, mode: 'bulkReject', shopId: null, title: t('Reject selected shops?') });
    };

    const submitReason = () => {
        if (reason.trim().length < 10) {
            setReasonError(t('Rejection reason must contain at least 10 characters.'));
            return;
        }

        if (reasonDialog.mode === 'bulkReject') {
            router.post(
                '/admin/shops/bulk-reject',
                { shop_ids: selectedIds, reason: reason.trim() },
                { preserveScroll: true, onSuccess: () => setSelectedIds([]) },
            );
        } else if (reasonDialog.mode === 'reject' && reasonDialog.shopId) {
            router.post(`/admin/shops/${reasonDialog.shopId}/reject`, { reason: reason.trim() }, { preserveScroll: true });
        } else if (reasonDialog.mode === 'suspend' && reasonDialog.shopId) {
            const days = Number.parseInt(duration, 10);
            if (!Number.isInteger(days) || days < 1 || days > 365) {
                setReasonError(t('Please enter a valid suspension duration between 1 and 365 days.'));
                return;
            }
            router.post(`/admin/shops/${reasonDialog.shopId}/suspend`, { reason: reason.trim(), duration_days: days }, { preserveScroll: true });
        }

        setReasonDialog({ open: false, mode: 'reject', shopId: null, title: '' });
    };

    const columns = [
        {
            key: 'select',
            header: (
                <input
                    type="checkbox"
                    className={styles.tableCheckbox}
                    checked={allSelected}
                    onChange={(event) => toggleAll(event.target.checked)}
                    aria-label={t('Select all shops')}
                />
            ),
            cell: (shop: Shop) => (
                <input
                    type="checkbox"
                    className={styles.tableCheckbox}
                    checked={selectedIds.includes(shop.id)}
                    onChange={(event) => toggleShop(shop.id, event.target.checked)}
                    aria-label={`${t('Select shop')} ${getShopName(shop)}`}
                />
            ),
        },
        {
            key: 'shop',
            header: t('Shop Name'),
            cell: (shop: Shop) => <ShopIdentity shop={shop} />,
        },
        {
            key: 'status',
            header: t('Status'),
            cell: (shop: Shop) => <ShopStatusBadge status={shop.shop_status} />,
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
            key: 'risk',
            header: t('Risk'),
            cell: (shop: Shop) => {
                const violations = shop.open_violations_count ?? 0;

                return (
                    <div className={styles.risk}>
                        <span className={cx(styles.riskValue, violations > 0 && styles.riskAlert)}>
                            {formatNumber(violations)} {t('Open Violations')}
                        </span>
                        <span className={styles.riskMeta}>
                            {t('Joined')} {formatDate(shop.created_at)}
                        </span>
                        <span className={styles.riskMeta}>
                            {t('Last Activity')} {formatRelative(shop.last_activity, t('N/A'))}
                        </span>
                    </div>
                );
            },
        },
        {
            key: 'actions',
            header: t('Actions'),
            cell: (shop: Shop) => {
                const actions = [
                    {
                        label: t('View'),
                        icon: Eye,
                        onClick: () => router.get(`/admin/shops/${shop.id}`),
                    },
                ];

                if (shop.shop_status === 'pending') {
                    actions.push(
                        { label: t('Approve'), icon: Check, onClick: () => handleShopAction(shop, 'approve') },
                        { label: t('Reject'), icon: X, onClick: () => handleShopAction(shop, 'reject') },
                    );
                }

                if (shop.shop_status === 'active') {
                    actions.push({ label: t('Suspend'), icon: PauseCircle, onClick: () => handleShopAction(shop, 'suspend') });
                }

                if (shop.shop_status === 'suspended') {
                    actions.push({ label: t('Reactivate'), icon: RotateCcw, onClick: () => handleShopAction(shop, 'reactivate') });
                }

                return <ActionDropdown actions={actions} />;
            },
        },
    ];

    const summaryItems = [
        { key: 'total', value: formatNumber(metrics?.total ?? 0), label: t('Total Shops') },
        { key: 'active', value: formatNumber(metrics?.active ?? 0), label: t('Active') },
        { key: 'pending', value: formatNumber(metrics?.pending ?? 0), label: t('Pending') },
        { key: 'suspended', value: formatNumber(metrics?.suspended ?? 0), label: t('Suspended') },
        { key: 'rejected', value: formatNumber(metrics?.rejected ?? 0), label: t('Rejected') },
    ];

    const paginationFilters = useMemo(() => {
        const entries = Object.entries(filters ?? {}).filter(([, value]) => value !== undefined && value !== null && value !== '');
        return Object.fromEntries(entries) as Record<string, string | number | boolean | undefined>;
    }, [filters]);

    const total = shops.total ?? 0;
    const hasFilters = Boolean(filters.search || filters.status || filters.date_from || filters.date_to);
    const rangeLabel = total > 0 ? `${formatNumber(shops.from ?? 0)}-${formatNumber(shops.to ?? 0)} / ${formatNumber(total)}` : formatNumber(0);

    return (
        <WorkspaceLayout>
            <Head title={t('Shop Management')} />

            <div className={styles.page}>
                <PageHeader
                    breadcrumbs={[
                        { label: t('Dashboard'), href: '/admin/dashboard' },
                        { label: t('Shops'), current: true },
                    ]}
                    title={t('Shop Management')}
                    count={formatNumber(total)}
                    actions={
                        <>
                            <Button asChild variant="secondary" size="sm">
                                <Link href="/admin/shops/dashboard">
                                    <BarChart3 aria-hidden="true" />
                                    {t('Shop Dashboard')}
                                </Link>
                            </Button>
                            <Button asChild variant="secondary" size="sm">
                                <Link href="/admin/shops/pending">
                                    <Clock aria-hidden="true" />
                                    {t('Pending Shops')}
                                </Link>
                            </Button>
                        </>
                    }
                />

                <form
                    className={cx(styles.filters, 'sn-glass-surface')}
                    aria-label={t('Filters')}
                    onSubmit={(event) => {
                        event.preventDefault();
                        handleApplyFilters();
                    }}
                >
                    <FormField className={styles.filterField} label={t('Search')} htmlFor="shop-search">
                        <Input
                            id="shop-search"
                            type="search"
                            value={localFilters.search || ''}
                            onChange={(event) => handleFilterChange('search', event.target.value)}
                            placeholder={t('Search shops...')}
                            leadingIcon={Search}
                            surface="glass"
                        />
                    </FormField>

                    <FormField className={styles.filterField} label={t('Status')} htmlFor="shop-status-filter">
                        <Select
                            id="shop-status-filter"
                            value={localFilters.status || ''}
                            onChange={(event) => handleFilterChange('status', event.target.value)}
                            surface="glass"
                        >
                            <option value="">{t('All Statuses')}</option>
                            <option value="pending">{t('Pending')}</option>
                            <option value="active">{t('Active')}</option>
                            <option value="suspended">{t('Suspended')}</option>
                            <option value="rejected">{t('Rejected')}</option>
                        </Select>
                    </FormField>

                    <div className={styles.filterActions}>
                        <Button type="button" variant="secondary" onClick={handleResetFilters}>
                            {t('Reset')}
                        </Button>
                        <Button type="submit" variant="primary" leftIcon={Search}>
                            {t('Apply')}
                        </Button>
                    </div>
                </form>

                <ShopRegister items={summaryItems} columns={5} ariaLabel={t('Shop Summary')} />

                {selectedIds.length > 0 && (
                    <div className={styles.bulkBar}>
                        <span className={styles.bulkCount}>
                            {selectedIds.length} {t('selected')}
                        </span>
                        <div className={styles.bulkActions}>
                            <Button type="button" variant="primary" size="sm" onClick={openBulkApprove}>
                                <Check aria-hidden="true" />
                                {t('Approve selected')}
                            </Button>
                            <Button type="button" variant="destructive" size="sm" onClick={openBulkReject}>
                                <X aria-hidden="true" />
                                {t('Reject selected')}
                            </Button>
                            <Button type="button" variant="ghost" size="sm" onClick={() => setSelectedIds([])}>
                                {t('Clear selection')}
                            </Button>
                        </div>
                    </div>
                )}

                <div className={styles.table}>
                    <DataTable
                        columns={columns}
                        data={shops.data}
                        headerTitle={t('Shop List')}
                        headerIcon={Store}
                        headerMeta={rangeLabel}
                        emptyMessage={hasFilters ? t('No shops match the filters.') : t('No shops found')}
                    />
                </div>

                <Pagination links={shops.links ?? []} filters={paginationFilters} />

                <ConfirmationModal
                    isOpen={confirm.open}
                    onClose={() => setConfirm({ open: false, title: '', message: '', run: () => {} })}
                    onConfirm={confirm.run}
                    title={confirm.title}
                    message={confirm.message}
                />

                <Dialog
                    open={reasonDialog.open}
                    onOpenChange={(open) => {
                        if (!open) {
                            setReasonDialog({ open: false, mode: 'reject', shopId: null, title: '' });
                        }
                    }}
                    title={reasonDialog.title}
                    size="md"
                    footer={
                        <>
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() => setReasonDialog({ open: false, mode: 'reject', shopId: null, title: '' })}
                            >
                                {t('Cancel')}
                            </Button>
                            <Button type="button" variant="primary" onClick={submitReason}>
                                {t('Confirm')}
                            </Button>
                        </>
                    }
                >
                    <div className={styles.dialogField}>
                        <label className={styles.dialogLabel} htmlFor="shop-reason">
                            {t('Reason')}
                        </label>
                        <Textarea
                            id="shop-reason"
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            placeholder={t('Provide a reason (min 10 characters).')}
                        />
                    </div>

                    {reasonDialog.mode === 'suspend' && (
                        <div className={styles.dialogField}>
                            <label className={styles.dialogLabel} htmlFor="shop-duration">
                                {t('Suspension days (1-365)')}
                            </label>
                            <Input
                                id="shop-duration"
                                type="number"
                                min="1"
                                max="365"
                                value={duration}
                                onChange={(event) => setDuration(event.target.value)}
                            />
                        </div>
                    )}

                    {reasonError && <p className={styles.formError}>{reasonError}</p>}
                </Dialog>
            </div>
        </WorkspaceLayout>
    );
}
