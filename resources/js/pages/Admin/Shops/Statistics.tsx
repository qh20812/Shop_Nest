import { Head, Link, router, usePage } from '@inertiajs/react';
import { Filter, Package, Users } from 'lucide-react';
import { useMemo, useState } from 'react';

import AnalyticsChart from '@/components/admin/analytics/AnalyticsChart';
import { PageHeader } from '@/components/layout/PageHeader';
import WorkspaceLayout from '@/components/layout/WorkspaceLayout';
import { Button } from '@/components/ui/button';
import FormField from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { cx } from '@/lib/cx';
import { formatNumber, formatVnd } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import ShopRegister from './components/ShopRegister';
import styles from './Shops.module.css';

interface ShopSummary {
    id: number;
    username?: string;
    first_name?: string;
    last_name?: string;
    shop_status?: string;
}

interface Statistics {
    products?: {
        total?: number;
        active?: number;
        inactive?: number;
        lowStockVariants?: number;
        outOfStockVariants?: number;
    };
    orders?: {
        orders?: number;
        itemsSold?: number;
        revenue?: number;
    };
    trend?: Array<{ month: string; orders: number; revenue: number }>;
    recentCustomers?: Array<{ id?: number; username?: string; first_name?: string; last_name?: string } | null>;
}

interface PageProps extends Record<string, unknown> {
    shop: ShopSummary;
    filters: { from?: string | null; to?: string | null };
    statistics: Statistics;
}

export default function Statistics() {
    const { t } = useTranslation();
    const { shop, filters = {}, statistics = {} } = usePage<PageProps>().props;

    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    const shopName = shop.username || `${shop.first_name ?? ''} ${shop.last_name ?? ''}`.trim() || `#${shop.id}`;

    const chartData = useMemo(() => (statistics.trend ?? []).map((point) => ({ label: point.month, value: point.revenue })), [statistics.trend]);

    const summaryItems = [
        { key: 'products', value: formatNumber(statistics.products?.total ?? 0), label: t('Total Products') },
        { key: 'orders', value: formatNumber(statistics.orders?.orders ?? 0), label: t('Orders') },
        { key: 'sold', value: formatNumber(statistics.orders?.itemsSold ?? 0), label: t('Items Sold') },
        { key: 'revenue', value: formatVnd(statistics.orders?.revenue ?? 0), label: t('Revenue') },
    ];

    const applyFilters = () => {
        router.get(`/admin/shops/${shop.id}/statistics`, { from: from || undefined, to: to || undefined }, { preserveState: true });
    };

    return (
        <WorkspaceLayout>
            <Head title={`${shopName} - ${t('Shop Statistics')}`} />

            <div className={styles.page}>
                <PageHeader
                    breadcrumbs={[
                        { label: t('Dashboard'), href: '/admin/dashboard' },
                        { label: t('Shops'), href: '/admin/shops' },
                        { label: shopName, href: `/admin/shops/${shop.id}` },
                        { label: t('Statistics'), current: true },
                    ]}
                    title={t('Shop Statistics')}
                    description={shopName}
                    actions={
                        <Button asChild variant="secondary" size="sm">
                            <Link href={`/admin/shops/${shop.id}`}>{t('Back to Shop')}</Link>
                        </Button>
                    }
                />

                <form
                    className={cx(styles.filters, 'sn-glass-surface')}
                    aria-label={t('Filters')}
                    onSubmit={(event) => {
                        event.preventDefault();
                        applyFilters();
                    }}
                >
                    <FormField className={styles.filterField} label={t('From')} htmlFor="statistics-from">
                        <Input id="statistics-from" type="date" value={from} onChange={(event) => setFrom(event.target.value)} surface="glass" />
                    </FormField>

                    <FormField className={styles.filterField} label={t('To')} htmlFor="statistics-to">
                        <Input id="statistics-to" type="date" value={to} onChange={(event) => setTo(event.target.value)} surface="glass" />
                    </FormField>

                    <div className={styles.filterActions}>
                        <Button type="submit" variant="primary" leftIcon={Filter}>
                            {t('Apply')}
                        </Button>
                    </div>
                </form>

                <ShopRegister items={summaryItems} columns={4} ariaLabel={t('Shop Summary')} />

                <AnalyticsChart
                    type="line"
                    data={chartData}
                    title={t('Revenue Trend')}
                    description={t('Monthly revenue for this shop')}
                    valueFormatter={formatVnd}
                    valueLabel={t('Revenue')}
                />

                <section className={styles.panel}>
                    <div className={styles.panelSection}>
                        <div className={styles.sectionHead}>
                            <h2 className={styles.sectionTitle}>
                                <Package aria-hidden="true" className={styles.sectionIcon} />
                                {t('Product Statistics')}
                            </h2>
                        </div>
                        <dl className={styles.facts}>
                            <div className={styles.fact}>
                                <dt className={styles.factLabel}>{t('Active')}</dt>
                                <dd className={styles.factValue}>{formatNumber(statistics.products?.active ?? 0)}</dd>
                            </div>
                            <div className={styles.fact}>
                                <dt className={styles.factLabel}>{t('Inactive')}</dt>
                                <dd className={styles.factValue}>{formatNumber(statistics.products?.inactive ?? 0)}</dd>
                            </div>
                            <div className={styles.fact}>
                                <dt className={styles.factLabel}>{t('Low Stock Variants')}</dt>
                                <dd className={styles.factValue}>{formatNumber(statistics.products?.lowStockVariants ?? 0)}</dd>
                            </div>
                            <div className={styles.fact}>
                                <dt className={styles.factLabel}>{t('Out of Stock Variants')}</dt>
                                <dd className={styles.factValue}>{formatNumber(statistics.products?.outOfStockVariants ?? 0)}</dd>
                            </div>
                        </dl>
                    </div>
                </section>

                <section className={styles.panel}>
                    <div className={styles.panelSection}>
                        <div className={styles.sectionHead}>
                            <h2 className={styles.sectionTitle}>
                                <Users aria-hidden="true" className={styles.sectionIcon} />
                                {t('Recent Customers')}
                            </h2>
                        </div>
                        {statistics.recentCustomers && statistics.recentCustomers.length > 0 ? (
                            <ul className={styles.logList}>
                                {statistics.recentCustomers.map((customer, index) => {
                                    const name = customer
                                        ? `${customer.first_name ?? ''} ${customer.last_name ?? ''}`.trim() || customer.username || '-'
                                        : '-';

                                    return (
                                        <li key={customer?.id ?? index} className={styles.logItem}>
                                            <span className={styles.logReason}>{name}</span>
                                        </li>
                                    );
                                })}
                            </ul>
                        ) : (
                            <p className={styles.muted}>{t('No customer activity recorded')}</p>
                        )}
                    </div>
                </section>
            </div>
        </WorkspaceLayout>
    );
}
