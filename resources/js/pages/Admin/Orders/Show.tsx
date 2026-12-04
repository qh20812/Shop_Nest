import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Package } from 'lucide-react';
import React from 'react';

import { PageHeader } from '@/components/layout/PageHeader';
import WorkspaceLayout from '@/components/layout/WorkspaceLayout';
import { Button } from '@/components/ui/button';
import { CopyButton } from '@/components/ui/copy-button';
import FormField from '@/components/ui/form-field';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import StatusBadge from '@/components/ui/status-badge';
import { Table } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, formatOrderCode } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import adminStyles from '@/components/admin/admin.module.css';
import styles from './Show.module.css';

interface TranslatedName {
    en?: string;
    vi?: string;
    [key: string]: string | undefined;
}

interface ProductImage {
    image_id: number;
    image_url: string;
    is_primary: boolean;
    display_order: number;
}

interface Product {
    product_id: number;
    name: string | TranslatedName;
    images?: ProductImage[];
}

interface Variant {
    variant_id: number;
    product_id: number;
    variant_name?: string | null;
    sku: string;
    price: number | string;
    option_values?: Record<string, string> | null;
    product?: Product | null;
}

interface OrderItem {
    order_item_id: number;
    quantity: number;
    unit_price: number | string;
    total_price: number | string;
    variant?: Variant | null;
}

interface Customer {
    first_name: string;
    last_name: string;
    email: string;
    phone_number?: string | null;
}

interface Address {
    name: string;
    phone: string | null;
    full_address: string;
    postal_code: string | null;
}

interface ShippingHistory {
    status: string;
    label: string;
    note?: string | null;
    at: string;
}

interface Shipping {
    provider: string;
    provider_name?: string | null;
    provider_label: string;
    tracking_number: string;
    tracking_url: string | null;
    status: string;
    status_label: string;
    history: ShippingHistory[];
}

interface Order {
    order_id: number;
    order_number: string;
    status: string;
    payment_status: string;
    payment_method?: number | string | null;
    created_at: string;
    shipped_at?: string | null;
    delivered_at?: string | null;
    notes?: string | null;
    total_amount: number | string;
    currency?: string | null;
    customer?: Customer | null;
    items?: OrderItem[];
}

interface OrderSummary {
    subtotal: number | string;
    shipping_fee: number | string;
    discount_amount: number | string;
    total_amount: number | string;
    paid_amount: number | string;
    refunded_amount: number | string;
}

interface PageProps {
    order: Order;
    orderSummary: OrderSummary;
    shipping_address: Address | null;
    shipping: Shipping | null;
    providers: Record<string, string>;
    canHandover: boolean;
    canConfirmCod: boolean;
    allowedStatuses: { value: string; label: string }[];
    [key: string]: unknown;
}

const toNumber = (value: number | string | null | undefined): number => {
    const numeric = typeof value === 'number' ? value : Number(value ?? 0);

    return Number.isFinite(numeric) ? numeric : 0;
};

const resolveName = (value: string | TranslatedName | null | undefined, locale: string, fallback: string): string => {
    if (!value) {
        return fallback;
    }

    if (typeof value === 'string') {
        return value;
    }

    return value[locale] || value.en || value.vi || Object.values(value)[0] || fallback;
};

const normalizeImageUrl = (value: string | null | undefined): string | null => {
    if (!value) {
        return null;
    }

    if (/^https?:\/\//i.test(value)) {
        return value;
    }

    if (value.startsWith('/')) {
        return value;
    }

    return `/storage/${value.replace(/^\/?storage\//, '')}`;
};

const SHIPPING_NEXT: Record<string, string[]> = {
    pending: ['in_transit', 'cancelled'],
    in_transit: ['out_for_delivery', 'delivered', 'cancelled'],
    out_for_delivery: ['delivered', 'cancelled'],
};

const SHIPPING_LABELS: Record<string, string> = {
    pending: 'Chờ lấy hàng',
    in_transit: 'Đang vận chuyển',
    out_for_delivery: 'Đang giao',
    delivered: 'Đã giao',
    cancelled: 'Đã huỷ',
};

export default function Show() {
    const { t, locale } = useTranslation();
    const { order, orderSummary, shipping_address, shipping, providers, canHandover, canConfirmCod } = usePage<PageProps>().props;

    const shipForm = useForm({
        shipping_provider: Object.keys(providers)[0] ?? '',
        provider_name: '',
        tracking_number: '',
    });
    const shippingStatusForm = useForm({ status: '' });
    const trackingForm = useForm({
        shipping_provider: Object.keys(providers)[0] ?? '',
        provider_name: '',
        tracking_number: '',
    });
    const [editingTracking, setEditingTracking] = React.useState(false);
    const refundForm = useForm({
        amount: '',
        reason: '',
        manual: false,
    });
    const codForm = useForm({});

    const currency = (order.currency || 'VND').toUpperCase();
    const formatAmount = (value: number | string | null | undefined) =>
        new Intl.NumberFormat('vi-VN', {
            style: 'currency',
            currency,
            maximumFractionDigits: 0,
        }).format(toNumber(value));

    const paymentMethodLabels: Record<string, string> = {
        '1': t('COD'),
        '2': t('Bank Transfer'),
        '3': t('Online Gateway'),
        '4': t('ShopNest wallet'),
        cod: t('COD'),
        stripe: t('Online Gateway'),
        wallet: t('ShopNest wallet'),
    };
    const paymentMethod = paymentMethodLabels[String(order.payment_method ?? '')] || t('Unknown');

    const customerName = order.customer ? `${order.customer.first_name} ${order.customer.last_name}` : t('Guest Customer');
    const items = order.items ?? [];
    const availableForRefund = Math.max(0, toNumber(orderSummary.paid_amount) - toNumber(orderSummary.refunded_amount));
    const canRefund = availableForRefund > 0;
    const nextShippingStatuses = shipping ? (SHIPPING_NEXT[shipping.status] ?? []) : [];
    const canEditTracking = shipping !== null && ['in_transit', 'out_for_delivery'].includes(shipping.status);

    const itemColumns = [
        {
            key: 'item',
            header: t('Item'),
            cell: (item: OrderItem) => {
                const productName = resolveName(item.variant?.product?.name, locale, t('Unnamed Product'));
                const image =
                    item.variant?.product?.images?.find((entry) => entry.is_primary)?.image_url || item.variant?.product?.images?.[0]?.image_url;
                const imageUrl = normalizeImageUrl(image);
                const variantLabel = item.variant?.variant_name || item.variant?.sku;

                return (
                    <div className={styles.itemCell}>
                        {imageUrl ? (
                            <img src={imageUrl} alt={productName} className={styles.itemThumb} />
                        ) : (
                            <span className={styles.itemPlaceholder} aria-hidden="true">
                                <Package className={styles.itemPlaceholderIcon} />
                            </span>
                        )}
                        <div className={styles.itemBody}>
                            <span className={styles.itemName}>{productName}</span>
                            {variantLabel && <span className={styles.itemMeta}>{variantLabel}</span>}
                        </div>
                    </div>
                );
            },
        },
        {
            key: 'quantity',
            header: t('Qty'),
            align: 'right' as const,
            cell: (item: OrderItem) => <span className={styles.qty}>{item.quantity}</span>,
        },
        {
            key: 'unit_price',
            header: t('Unit Price'),
            align: 'right' as const,
            cell: (item: OrderItem) => <span className={styles.amount}>{formatAmount(item.unit_price)}</span>,
        },
        {
            key: 'total_price',
            header: t('Total'),
            align: 'right' as const,
            cell: (item: OrderItem) => <span className={styles.amount}>{formatAmount(item.total_price)}</span>,
        },
    ];

    const totals = [
        { key: 'subtotal', label: t('Subtotal'), value: orderSummary.subtotal },
        { key: 'shipping', label: t('Shipping Fee'), value: orderSummary.shipping_fee },
        ...(toNumber(orderSummary.discount_amount) > 0 ? [{ key: 'discount', label: t('Discount'), value: orderSummary.discount_amount }] : []),
        { key: 'total', label: t('Total'), value: orderSummary.total_amount, strong: true },
        { key: 'paid', label: t('Paid'), value: orderSummary.paid_amount },
        ...(toNumber(orderSummary.refunded_amount) > 0 ? [{ key: 'refunded', label: t('Refunded'), value: orderSummary.refunded_amount }] : []),
    ];

    const handleHandover = (event: React.FormEvent) => {
        event.preventDefault();
        shipForm.post(`/admin/orders/${order.order_id}/shipment`, { preserveScroll: true });
    };

    const handleShippingStatus = (event: React.FormEvent) => {
        event.preventDefault();

        if (!shippingStatusForm.data.status) {
            return;
        }

        shippingStatusForm.patch(`/admin/orders/${order.order_id}/shipment`, { preserveScroll: true });
    };

    const openTrackingEditor = () => {
        if (!shipping) {
            return;
        }

        trackingForm.setData({
            shipping_provider: shipping.provider,
            provider_name: shipping.provider_name ?? '',
            tracking_number: shipping.tracking_number,
        });
        trackingForm.clearErrors();
        setEditingTracking(true);
    };

    const handleTracking = (event: React.FormEvent) => {
        event.preventDefault();

        trackingForm.patch(`/admin/orders/${order.order_id}/shipment/tracking`, {
            preserveScroll: true,
            onSuccess: () => setEditingTracking(false),
        });
    };

    const handleConfirmCod = () => {
        codForm.post(`/admin/orders/${order.order_id}/confirm-cod`, { preserveScroll: true });
    };

    const handleRefund = (event: React.FormEvent) => {
        event.preventDefault();
        refundForm.post(`/admin/orders/${order.order_id}/refund`, {
            preserveScroll: true,
            onSuccess: () => refundForm.reset(),
        });
    };

    return (
        <WorkspaceLayout>
            <Head title={`${t('Order Details')} - ${order.order_number}`} />

            <div className={adminStyles.stack}>
                <PageHeader
                    breadcrumbs={[
                        { label: t('Dashboard'), href: '/admin/dashboard' },
                        { label: t('Orders'), href: '/admin/orders' },
                        { label: formatOrderCode(order.order_number), current: true },
                    ]}
                    title={`${t('Order')} ${formatOrderCode(order.order_number)}`}
                    description={
                        <span className={styles.headerMeta}>
                            <StatusBadge status={order.status} type="order" />
                            <StatusBadge status={order.payment_status} type="payment" />
                            <span>{formatDateTime(order.created_at)}</span>
                        </span>
                    }
                    actions={
                        <Button asChild variant="secondary" size="sm">
                            <Link href="/admin/orders">{t('Back to List')}</Link>
                        </Button>
                    }
                />

                <div className={styles.layout}>
                    <div className={styles.main}>
                        <section className={styles.panel} aria-labelledby="orderItems">
                            <div className={styles.section}>
                                <div className={styles.sectionHead}>
                                    <h2 id="orderItems" className={styles.sectionTitle}>
                                        {t('Order Items')}
                                    </h2>
                                    <span className={styles.sectionMeta}>
                                        {items.length} {t('Items')}
                                    </span>
                                </div>

                                <Table
                                    columns={itemColumns}
                                    data={items}
                                    rowKey="order_item_id"
                                    empty={<span className={styles.empty}>{t('No products')}</span>}
                                />
                            </div>

                            <div className={styles.section}>
                                <h2 className={styles.sectionTitle}>{t('Payment Summary')}</h2>
                                <dl className={styles.totals}>
                                    {totals.map((entry) => (
                                        <div key={entry.key} className={entry.strong ? styles.totalRowStrong : styles.totalRow}>
                                            <dt className={styles.totalLabel}>{entry.label}</dt>
                                            <dd className={styles.totalValue}>{formatAmount(entry.value)}</dd>
                                        </div>
                                    ))}
                                </dl>
                            </div>
                        </section>
                    </div>

                    <aside className={styles.rail} aria-label={t('Order Summary')}>
                        <section className={styles.railSection}>
                            <h2 className={styles.sectionTitle}>{t('Customer')}</h2>
                            <p className={styles.customerName}>{customerName}</p>
                            {order.customer?.email && <p className={styles.meta}>{order.customer.email}</p>}
                            {order.customer?.phone_number && <p className={styles.meta}>{order.customer.phone_number}</p>}
                        </section>

                        <section className={styles.railSection}>
                            <h2 className={styles.sectionTitle}>{t('Shipping Address')}</h2>
                            {shipping_address ? (
                                <address className={styles.address}>
                                    {shipping_address.name && <span>{shipping_address.name}</span>}
                                    {shipping_address.full_address && <span>{shipping_address.full_address}</span>}
                                    {shipping_address.phone && (
                                        <span className={styles.valueWithAction}>
                                            {shipping_address.phone}
                                            <CopyButton value={shipping_address.phone} label={t('Copy phone number')} />
                                        </span>
                                    )}
                                    {shipping_address.postal_code && <span>{shipping_address.postal_code}</span>}
                                </address>
                            ) : (
                                <p className={styles.meta}>{t('No shipping address')}</p>
                            )}
                        </section>

                        <section className={styles.railSection}>
                            <h2 className={styles.sectionTitle}>{t('Payment')}</h2>
                            <dl className={styles.facts}>
                                <div className={styles.fact}>
                                    <dt className={styles.factLabel}>{t('Payment Method')}</dt>
                                    <dd className={styles.factValue}>{paymentMethod}</dd>
                                </div>
                                <div className={styles.fact}>
                                    <dt className={styles.factLabel}>{t('Payment Status')}</dt>
                                    <dd className={styles.factValue}>
                                        <StatusBadge status={order.payment_status} type="payment" />
                                    </dd>
                                </div>
                                <div className={styles.fact}>
                                    <dt className={styles.factLabel}>{t('Created Date')}</dt>
                                    <dd className={styles.factValue}>{formatDateTime(order.created_at)}</dd>
                                </div>
                                {order.shipped_at && (
                                    <div className={styles.fact}>
                                        <dt className={styles.factLabel}>{t('Shipped At')}</dt>
                                        <dd className={styles.factValue}>{formatDateTime(order.shipped_at)}</dd>
                                    </div>
                                )}
                                {order.delivered_at && (
                                    <div className={styles.fact}>
                                        <dt className={styles.factLabel}>{t('Delivered At')}</dt>
                                        <dd className={styles.factValue}>{formatDateTime(order.delivered_at)}</dd>
                                    </div>
                                )}
                            </dl>
                        </section>

                        <section className={styles.railSection}>
                            <h2 className={styles.sectionTitle}>{t('Shipment')}</h2>
                            {shipping ? (
                                <>
                                    <dl className={styles.facts}>
                                        <div className={styles.fact}>
                                            <dt className={styles.factLabel}>{t('Carrier')}</dt>
                                            <dd className={styles.factValue}>{shipping.provider_label}</dd>
                                        </div>
                                        <div className={styles.fact}>
                                            <dt className={styles.factLabel}>{t('Tracking number')}</dt>
                                            <dd className={styles.factValue}>
                                                <span className={styles.valueWithAction}>
                                                    <span>{shipping.tracking_number}</span>
                                                    <CopyButton value={shipping.tracking_number} label={t('Copy tracking number')} />
                                                </span>
                                            </dd>
                                        </div>
                                        <div className={styles.fact}>
                                            <dt className={styles.factLabel}>{t('Status')}</dt>
                                            <dd className={styles.factValue}>{shipping.status_label}</dd>
                                        </div>
                                    </dl>

                                    <div className={styles.actionForm}>
                                        {shipping.tracking_url && (
                                            <Button asChild variant="secondary" size="sm">
                                                <a href={shipping.tracking_url} target="_blank" rel="noreferrer">
                                                    {t('Track shipment')}
                                                </a>
                                            </Button>
                                        )}
                                        {canEditTracking && !editingTracking && (
                                            <Button type="button" variant="secondary" size="sm" onClick={openTrackingEditor}>
                                                {t('Edit tracking number')}
                                            </Button>
                                        )}
                                    </div>

                                    {editingTracking && (
                                        <form className={styles.actionForm} onSubmit={handleTracking}>
                                            <FormField
                                                label={t('Carrier')}
                                                htmlFor="admin-tracking-carrier"
                                                error={trackingForm.errors.shipping_provider}
                                            >
                                                <Select
                                                    id="admin-tracking-carrier"
                                                    value={trackingForm.data.shipping_provider}
                                                    onChange={(event) => trackingForm.setData('shipping_provider', event.target.value)}
                                                >
                                                    {Object.entries(providers).map(([value, label]) => (
                                                        <option key={value} value={value}>
                                                            {label}
                                                        </option>
                                                    ))}
                                                </Select>
                                            </FormField>
                                            {trackingForm.data.shipping_provider === 'other' && (
                                                <FormField
                                                    label={t('Carrier name')}
                                                    htmlFor="admin-tracking-carrier-name"
                                                    error={trackingForm.errors.provider_name}
                                                >
                                                    <Input
                                                        id="admin-tracking-carrier-name"
                                                        value={trackingForm.data.provider_name}
                                                        onChange={(event) => trackingForm.setData('provider_name', event.target.value)}
                                                    />
                                                </FormField>
                                            )}
                                            <FormField
                                                label={t('Tracking number')}
                                                htmlFor="admin-tracking-number"
                                                error={trackingForm.errors.tracking_number}
                                            >
                                                <Input
                                                    id="admin-tracking-number"
                                                    value={trackingForm.data.tracking_number}
                                                    onChange={(event) => trackingForm.setData('tracking_number', event.target.value)}
                                                />
                                            </FormField>
                                            <div className={styles.actionForm}>
                                                <Button type="submit" variant="primary" loading={trackingForm.processing}>
                                                    {t('Update')}
                                                </Button>
                                                <Button type="button" variant="secondary" onClick={() => setEditingTracking(false)}>
                                                    {t('Cancel')}
                                                </Button>
                                            </div>
                                        </form>
                                    )}

                                    {nextShippingStatuses.length > 0 && (
                                        <form className={styles.actionForm} onSubmit={handleShippingStatus}>
                                            <FormField label={t('Shipping status')} htmlFor="admin-shipping-status">
                                                <Select
                                                    id="admin-shipping-status"
                                                    value={shippingStatusForm.data.status}
                                                    onChange={(event) => shippingStatusForm.setData('status', event.target.value)}
                                                >
                                                    <option value="">{t('Update shipping status')}</option>
                                                    {nextShippingStatuses.map((value) => (
                                                        <option key={value} value={value}>
                                                            {SHIPPING_LABELS[value] ?? value}
                                                        </option>
                                                    ))}
                                                </Select>
                                            </FormField>
                                            <Button type="submit" variant="primary" loading={shippingStatusForm.processing}>
                                                {t('Update')}
                                            </Button>
                                        </form>
                                    )}

                                    {shipping.history.length > 0 && (
                                        <ul className={styles.timeline}>
                                            {shipping.history.map((entry, index) => (
                                                <li key={`${entry.status}-${index}`} className={styles.timelineItem}>
                                                    <span className={styles.customerName}>{entry.label}</span>
                                                    <span className={styles.meta}>{formatDateTime(entry.at)}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </>
                            ) : canHandover ? (
                                <form className={styles.actionForm} onSubmit={handleHandover}>
                                    <FormField label={t('Carrier')} htmlFor="admin-carrier">
                                        <Select
                                            id="admin-carrier"
                                            value={shipForm.data.shipping_provider}
                                            onChange={(event) => shipForm.setData('shipping_provider', event.target.value)}
                                        >
                                            {Object.entries(providers).map(([value, label]) => (
                                                <option key={value} value={value}>
                                                    {label}
                                                </option>
                                            ))}
                                        </Select>
                                    </FormField>
                                    {shipForm.data.shipping_provider === 'other' && (
                                        <FormField label={t('Carrier name')} htmlFor="admin-carrier-name" error={shipForm.errors.provider_name}>
                                            <Input
                                                id="admin-carrier-name"
                                                value={shipForm.data.provider_name}
                                                onChange={(event) => shipForm.setData('provider_name', event.target.value)}
                                            />
                                        </FormField>
                                    )}
                                    <FormField label={t('Tracking number')} htmlFor="admin-tracking" error={shipForm.errors.tracking_number}>
                                        <Input
                                            id="admin-tracking"
                                            value={shipForm.data.tracking_number}
                                            onChange={(event) => shipForm.setData('tracking_number', event.target.value)}
                                        />
                                    </FormField>
                                    <Button type="submit" variant="primary" loading={shipForm.processing}>
                                        {t('Hand over to carrier')}
                                    </Button>
                                </form>
                            ) : (
                                <p className={styles.meta}>{t('No shipping information yet.')}</p>
                            )}
                        </section>

                        {canConfirmCod && (
                            <section className={styles.railSection}>
                                <h2 className={styles.sectionTitle}>{t('COD')}</h2>
                                <p className={styles.helper}>{t('Mark as paid after the carrier collects cash.')}</p>
                                <Button type="button" variant="primary" loading={codForm.processing} onClick={handleConfirmCod}>
                                    {t('Confirm COD collected')}
                                </Button>
                            </section>
                        )}

                        {order.notes && (
                            <section className={styles.railSection}>
                                <h2 className={styles.sectionTitle}>{t('Notes')}</h2>
                                <p className={styles.notes}>{order.notes}</p>
                            </section>
                        )}

                        {canRefund && (
                            <section className={styles.railSection}>
                                <h2 className={styles.sectionTitle}>{t('Refund')}</h2>
                                <p className={styles.helper}>
                                    {t('Available for refund')}: {formatAmount(availableForRefund)}
                                </p>
                                <form className={styles.actionForm} onSubmit={handleRefund}>
                                    <FormField label={t('Amount')} htmlFor="refund-amount" error={refundForm.errors.amount}>
                                        <Input
                                            id="refund-amount"
                                            type="number"
                                            min="0.01"
                                            max={availableForRefund}
                                            step="0.01"
                                            value={refundForm.data.amount}
                                            onChange={(event) => refundForm.setData('amount', event.target.value)}
                                        />
                                    </FormField>
                                    <FormField label={t('Reason')} htmlFor="refund-reason" error={refundForm.errors.reason}>
                                        <Textarea
                                            id="refund-reason"
                                            rows={3}
                                            value={refundForm.data.reason}
                                            onChange={(event) => refundForm.setData('reason', event.target.value)}
                                        />
                                    </FormField>
                                    <label className={styles.checkbox}>
                                        <input
                                            type="checkbox"
                                            checked={refundForm.data.manual}
                                            onChange={(event) => refundForm.setData('manual', event.target.checked)}
                                        />
                                        <span>{t('Record manually (no Stripe call)')}</span>
                                    </label>
                                    <Button type="submit" variant="primary" loading={refundForm.processing}>
                                        {t('Refund')}
                                    </Button>
                                </form>
                            </section>
                        )}
                    </aside>
                </div>
            </div>
        </WorkspaceLayout>
    );
}
