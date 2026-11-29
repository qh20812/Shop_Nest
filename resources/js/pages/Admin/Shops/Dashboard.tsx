import { Head, Link, router, usePage } from '@inertiajs/react';
import { Store } from 'lucide-react';
import { useMemo } from 'react';

import AnalyticsChart from '@/components/admin/analytics/AnalyticsChart';
import { PageHeader } from '@/components/layout/PageHeader';
import WorkspaceLayout from '@/components/layout/WorkspaceLayout';
import { Button } from '@/components/ui/button';
import DataTable from '@/components/ui/data-table';
import FormField from '@/components/ui/form-field';
import { Select } from '@/components/ui/select';
import { cx } from '@/lib/cx';
import { formatNumber, formatVnd } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import ShopRegister from './components/ShopRegister';
import ShopStatusBadge from './components/ShopStatusBadge';
import styles from './Shops.module.css';

interface TopShop {
    id: number;
    username: string;
    shop_status: string;
    total_revenue: number;
}

interface ShopMetrics {
    totalShops: number;
    activeShops: number;
    pendingShops: number;
    suspendedShops: number;
    rejectedShops: number;
    totalRevenue: number;
    topShops: TopShop[];
}

interface TrendPoint {
    month: string;
    revenue: number;
}

interface PageProps extends Record<string, unknown> {
    metrics: ShopMetrics;
    trend: TrendPoint[];
    filters: { months: number };
}

export default function Dashboard() {
    const { t } = useTranslation();
    const { metrics, trend = [], filters } = usePage<PageProps>().props;
    const months = filters?.months ?? 6;

    const chartData = useMemo(() => trend.map((point) => ({ label: point.month, value: point.revenue })), [trend]);

    const summaryItems = [
        { key: 'total', value: formatNumber(metrics.totalShops), label: t('Total Shops') },
        { key: 'active', value: formatNumber(metrics.activeShops), label: t('Active') },
        { key: 'pending', value: formatNumber(metrics.pendingShops), label: t('Pending') },
        { key: 'suspended', value: formatNumber(metrics.suspendedShops), label: t('Suspended') },
        { key: 'rejected', value: formatNumber(metrics.rejectedShops), label: t('Rejected') },
        { key: 'revenue', value: formatVnd(metrics.totalRevenue), label: t('Total Revenue') },
    ];

    const columns = [
        {
            key: 'username',
            header: t('Shop'),
            cell: (shop: TopShop) => <span className={styles.shopName}>{shop.username}</span>,
        },
        {
            key: 'shop_status',
            header: t('Status'),
            cell: (shop: TopShop) => <ShopStatusBadge status={shop.shop_status} />,
        },
        {
            key: 'total_revenue',
            header: t('Revenue'),
            align: 'right' as const,
            cell: (shop: TopShop) => <span className={styles.amount}>{formatVnd(Number(shop.total_revenue ?? 0))}</span>,
        },
    ];

    return (
        <WorkspaceLayout>
            <Head title={t('Shop Dashboard')} />

            <div className={styles.page}>
                <PageHeader
                    breadcrumbs={[
                        { label: t('Dashboard'), href: '/admin/dashboard' },
                        { label: t('Shops'), href: '/admin/shops' },
                        { label: t('Shop Dashboard'), current: true },
                    ]}
                    title={t('Shop Dashboard')}
                    actions={
                        <Button asChild variant="secondary" size="sm">
                            <Link href="/admin/shops">{t('Back to Shops')}</Link>
                        </Button>
                    }
                />

                <ShopRegister items={summaryItems} columns={6} ariaLabel={t('Shop Summary')} />

                <form
                    className={cx(styles.filters, styles.filterSingle, 'sn-glass-surface')}
                    aria-label={t('Filters')}
                    onSubmit={(event) => event.preventDefault()}
                >
                    <FormField className={styles.filterField} label={t('Trend range')} htmlFor="shop-trend-range">
                        <Select
                            id="shop-trend-range"
                            value={String(months)}
                            surface="glass"
                            onChange={(event) => router.get('/admin/shops/dashboard', { months: event.target.value }, { preserveState: true })}
                        >
                            <option value="3">{t('Last 3 months')}</option>
                            <option value="6">{t('Last 6 months')}</option>
                            <option value="12">{t('Last 12 months')}</option>
                        </Select>
                    </FormField>
                </form>

                <AnalyticsChart
                    type="line"
                    data={chartData}
                    title={t('Revenue Trend')}
                    description={t('Global shop revenue by month')}
                    valueFormatter={formatVnd}
                    valueLabel={t('Revenue')}
                />

                <div className={styles.table}>
                    <DataTable
                        columns={columns}
                        data={metrics.topShops ?? []}
                        headerTitle={t('Top Shops')}
                        headerIcon={Store}
                        emptyMessage={t('No shop revenue recorded')}
                    />
                </div>
            </div>
        </WorkspaceLayout>
    );
}
