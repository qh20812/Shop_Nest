import { Head, usePage } from '@inertiajs/react';
import { AlertTriangle, Receipt, TrendingUp } from 'lucide-react';
import { useMemo } from 'react';

import { PageHeader } from '@/components/layout/PageHeader';
import WorkspaceLayout from '@/components/layout/WorkspaceLayout';
import DataTable, { type DataTableColumn } from '@/components/ui/data-table';
import LedgerPanel from '@/components/ui/ledger-panel';
import StatRail, { type StatRailItem } from '@/components/ui/stat-rail';
import StatusBadge from '@/components/ui/status-badge';
import TextLink from '@/components/ui/text-link';
import { formatDate, formatDecimal, formatOrderCode, formatVnd } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import styles from '../seller.module.css';
import page from './Dashboard.module.css';

interface ShopStats {
    total_revenue: number;
    total_orders: number;
    unique_customers: number;
    monthly_revenue_growth: number;
    low_stock_alerts: number;
    pending_orders_count: number;
    average_order_value: number;
    top_selling_product: string | null;
}

interface Customer {
    id?: number;
    username: string;
    first_name?: string;
    last_name?: string;
    avatar?: string;
    avatar_url?: string;
}

interface Order {
    id?: number;
    order_id?: number;
    order_number?: string;
    created_at: string;
    status: string;
    total_amount?: number | string;
    total_amount_base?: number | string;
    total_amount_converted?: number;
    currency_code?: string;
    customer: Customer;
    items?: Array<{
        product_name: string;
        quantity: number;
        total_price: number;
    }>;
}

interface TopSellingProduct {
    product_id: number;
    name: string;
    total_quantity: number;
    total_revenue: number;
}

interface StockAlert {
    product_name: string;
    stock_quantity: number;
    variant_id: number;
    product_id: number;
}

interface SellerDashboardProps extends Record<string, unknown> {
    shopStats?: ShopStats;
    recentOrders?: Order[];
    topSellingProducts?: TopSellingProduct[];
    stockAlerts?: StockAlert[] | number;
}

type RankedProduct = TopSellingProduct & { rank: number };

const MAX_STOCK_ROWS = 5;

export default function Index() {
    const { t } = useTranslation();
    const props = usePage<SellerDashboardProps>().props;

    const shopStats = props.shopStats ?? {
        total_revenue: 0,
        total_orders: 0,
        unique_customers: 0,
        monthly_revenue_growth: 0,
        low_stock_alerts: 0,
        pending_orders_count: 0,
        average_order_value: 0,
        top_selling_product: null,
    };

    const recentOrders = props.recentOrders ?? [];
    const stockAlerts = Array.isArray(props.stockAlerts) ? props.stockAlerts : [];

    const breadcrumbs = [
        { label: t('Dashboard'), href: '/seller/dashboard' },
        { label: t('Overview'), current: true },
    ];

    const growth = Number.isFinite(shopStats.monthly_revenue_growth) ? shopStats.monthly_revenue_growth : 0;
    const growthTone = growth > 0 ? 'success' : growth < 0 ? 'danger' : 'muted';
    const growthValue = `${growth > 0 ? '+' : ''}${formatDecimal(growth)}%`;

    const railItems: StatRailItem[] = [
        {
            key: 'revenue',
            label: t('Total Revenue'),
            value: formatVnd(shopStats.total_revenue),
            note: `${growthValue} ${t('vs. last month')}`,
            noteTone: growthTone,
            tooltip: t('Revenue growth compared to last month'),
        },
        {
            key: 'orders',
            label: t('Total Orders'),
            value: shopStats.total_orders.toLocaleString('vi-VN'),
            tooltip: t('Total completed orders'),
        },
        {
            key: 'customers',
            label: t('Unique Customers'),
            value: shopStats.unique_customers.toLocaleString('vi-VN'),
            tooltip: t('Total unique customers served'),
        },
        {
            key: 'average',
            label: t('Average Order Value'),
            value: formatVnd(shopStats.average_order_value),
        },
        {
            key: 'pending',
            label: t('Pending Orders'),
            value: shopStats.pending_orders_count.toLocaleString('vi-VN'),
            tooltip: t('Pending orders awaiting action'),
        },
    ];

    const rankedProducts = useMemo<RankedProduct[]>(
        () => (props.topSellingProducts ?? []).map((product, index) => ({ ...product, rank: index + 1 })),
        [props.topSellingProducts],
    );

    const orderColumns = useMemo<DataTableColumn<Order>[]>(
        () => [
            {
                key: 'order',
                header: t('Order Code'),
                cell: (order) => {
                    const href = order.order_id ? `/seller/orders/${order.order_id}` : null;
                    const code = formatOrderCode(order.order_number);

                    return (
                        <div className={styles.cellStack}>
                            {href && code ? (
                                <TextLink href={href} tone="ink" underline={false} className={page.orderCode}>
                                    {code}
                                </TextLink>
                            ) : (
                                <span className={styles.cellTitle}>{code || '-'}</span>
                            )}
                            <span className={styles.cellMeta}>{formatDate(order.created_at)}</span>
                        </div>
                    );
                },
            },
            {
                key: 'customer',
                header: t('Customer'),
                cell: (order) => (
                    <div className={styles.cellStack}>
                        <span className={styles.cellTitle}>{order.customer?.username || t('Unknown')}</span>
                        <span className={styles.cellMeta}>
                            {[order.customer?.first_name, order.customer?.last_name].filter(Boolean).join(' ') || ' '}
                        </span>
                    </div>
                ),
            },
            {
                key: 'status',
                header: t('Status'),
                cell: (order) => <StatusBadge status={order.status} type="order" />,
            },
            {
                key: 'total',
                header: t('Total Amount'),
                align: 'right',
                cell: (order) => {
                    const totalForDisplay =
                        typeof order.total_amount_converted === 'number'
                            ? order.total_amount_converted
                            : Number(order.total_amount ?? order.total_amount_base ?? 0);

                    return <span className={styles.price}>{formatVnd(totalForDisplay)}</span>;
                },
            },
            {
                key: 'products',
                header: t('Products'),
                className: page.hideSm,
                mobile: 'hide',
                cell: (order) => {
                    const items = order.items ?? [];

                    if (items.length === 0) {
                        return <span className={styles.faint}>-</span>;
                    }

                    return (
                        <div className={styles.cellStack}>
                            {items.slice(0, 2).map((item, index) => (
                                <span key={index} className={styles.cellMeta}>
                                    {item.product_name} ({item.quantity})
                                </span>
                            ))}
                            {items.length > 2 && (
                                <span className={styles.faint}>
                                    +{items.length - 2} {t('more')}
                                </span>
                            )}
                        </div>
                    );
                },
            },
        ],
        [t],
    );

    const productColumns = useMemo<DataTableColumn<RankedProduct>[]>(
        () => [
            {
                key: 'product',
                header: t('Product'),
                cell: (product) => (
                    <div className={page.rankRow}>
                        <span className={page.rankIndex}>{product.rank}</span>
                        <TextLink href={`/seller/products/${product.product_id}`} tone="ink" underline={false}>
                            {product.name}
                        </TextLink>
                    </div>
                ),
            },
            {
                key: 'quantity',
                header: t('Quantity Sold'),
                align: 'right',
                cell: (product) => <span className={styles.numeric}>{product.total_quantity.toLocaleString('vi-VN')}</span>,
            },
            {
                key: 'revenue',
                header: t('Revenue'),
                align: 'right',
                cell: (product) => <span className={styles.price}>{formatVnd(product.total_revenue)}</span>,
            },
        ],
        [t],
    );

    const stockItems = stockAlerts.slice(0, MAX_STOCK_ROWS).map((alert) => ({
        key: alert.variant_id,
        primary: (
            <TextLink href={`/seller/products/${alert.product_id}`} tone="ink" underline={false}>
                {alert.product_name}
            </TextLink>
        ),
        secondary: `${t('Left in stock')} ${alert.stock_quantity.toLocaleString('vi-VN')}`,
    }));

    return (
        <WorkspaceLayout>
            <Head title={t('Seller Dashboard')} />

            <div className={page.page}>
                <PageHeader breadcrumbs={breadcrumbs} title={t('Seller Dashboard')} />

                <StatRail items={railItems} label={t('Shop overview')} compactValues />

                <div className={page.board}>
                    <div className={page.tableWrap}>
                        <DataTable
                            columns={orderColumns}
                            data={recentOrders}
                            headerTitle={t('Recent Orders')}
                            headerIcon={Receipt}
                            headerMeta={recentOrders.length}
                            emptyMessage={t('No recent orders')}
                        />
                    </div>

                    <LedgerPanel
                        id="seller-stock-alerts"
                        icon={AlertTriangle}
                        title={t('Stock Alerts')}
                        meta={`${stockAlerts.length} ${t('items')}`}
                        items={stockItems}
                        empty={t('No low stock alerts at this time')}
                    />
                </div>

                <div className={page.tableWrap}>
                    <DataTable
                        columns={productColumns}
                        data={rankedProducts}
                        headerTitle={t('Top Selling Products')}
                        headerIcon={TrendingUp}
                        headerMeta={rankedProducts.length}
                        emptyMessage={t('No sales data yet')}
                    />
                </div>
            </div>
        </WorkspaceLayout>
    );
}
