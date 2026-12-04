import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, CreditCard, MapPin, Package, Receipt, Truck, User } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import WorkspaceLayout from '@/components/layout/WorkspaceLayout';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { CopyButton } from '@/components/ui/copy-button';
import { Dialog } from '@/components/ui/dialog';
import FormField from '@/components/ui/form-field';
import Header from '@/components/ui/header';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import StatusBadge from '@/components/ui/status-badge';
import { Table, type ColumnDef } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, formatVnd } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import styles from '../seller.module.css';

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

interface OrderItem {
    order_item_id: number;
    quantity: number;
    unit_price: number | string;
    total_price: number | string;
    variant?: {
        variant_name?: string | null;
        sku?: string | null;
        product?: { name?: string | Record<string, string> | null } | null;
    } | null;
}

interface ShippingAddress {
    name: string;
    phone: string | null;
    full_address: string;
    postal_code: string | null;
}

interface PageProps extends Record<string, unknown> {
    order: {
        order_id: number;
        order_number: string;
        status: string;
        payment_status: string;
        payment_method: string | number;
        shipping_fee: number | string;
        total_amount: number | string;
        created_at: string;
        customer?: { first_name?: string; last_name?: string; email?: string; phone_number?: string | null } | null;
        items?: OrderItem[];
        statusEvents?: { id: number; to_status: string; note?: string | null; created_at: string }[];
    };
    shipping_address: ShippingAddress | null;
    allowedStatuses: { value: string; label: string }[];
    shipping: Shipping | null;
    providers: Record<string, string>;
    canHandover: boolean;
    errors: Record<string, string>;
}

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

const productName = (item: OrderItem): string => {
    const name = item.variant?.product?.name;

    if (!name) {
        return '-';
    }

    return typeof name === 'string' ? name : name.vi || name.en || Object.values(name)[0] || '-';
};

export default function Show() {
    const { t } = useTranslation();
    const { order, allowedStatuses, shipping_address, shipping, providers, canHandover, errors } = usePage<PageProps>().props;

    const [cancelOpen, setCancelOpen] = useState(false);
    const [cancelReason, setCancelReason] = useState('');
    const [cancelProcessing, setCancelProcessing] = useState(false);
    const [provider, setProvider] = useState(Object.keys(providers)[0] ?? '');
    const [providerName, setProviderName] = useState('');
    const [tracking, setTracking] = useState('');
    const [shippingStatus, setShippingStatus] = useState('');
    const [editingTracking, setEditingTracking] = useState(false);

    const trackingForm = useForm({
        shipping_provider: Object.keys(providers)[0] ?? '',
        provider_name: '',
        tracking_number: '',
    });

    const canConfirm = order.status === 'pending_confirmation';
    const canCancel = allowedStatuses.some((option) => option.value === 'cancelled');
    const canEditTracking = shipping !== null && ['in_transit', 'out_for_delivery'].includes(shipping.status);

    const customerName = order.customer ? `${order.customer.first_name ?? ''} ${order.customer.last_name ?? ''}`.trim() : '-';
    const itemRows = order.items ?? [];
    const nextShippingStatuses = shipping ? (SHIPPING_NEXT[shipping.status] ?? []) : [];

    const nextStep = (() => {
        switch (order.status) {
            case 'pending_confirmation':
                return { title: t('Confirm order'), description: t('Confirm this order so you can prepare it for delivery.') };
            case 'processing':
            case 'pending_assignment':
                return {
                    title: t('Hand over to the carrier'),
                    description: t('Create the shipment with the carrier yourself, then paste the tracking number below.'),
                };
            case 'assigned_to_shipper':
            case 'delivering':
                return {
                    title: t('Update shipping status'),
                    description: t('The customer is notified every time you update the shipment.'),
                };
            case 'delivered':
                return { title: t('Delivered'), description: t('Waiting for the customer to confirm delivery.') };
            case 'completed':
                return { title: t('Completed'), description: t('This order is complete.') };
            case 'cancelled':
                return { title: t('Cancelled'), description: t('This order was cancelled.') };
            case 'returned':
                return { title: t('Returned'), description: t('This order was returned.') };
            default:
                return { title: t('Order progress'), description: '' };
        }
    })();

    const columns: ColumnDef<OrderItem>[] = [
        { key: 'product', header: t('Product'), cell: (item) => <span className={styles.cellTitle}>{productName(item)}</span> },
        {
            key: 'variant',
            header: t('Variant'),
            cell: (item) => <span className={styles.cellMeta}>{item.variant?.variant_name || item.variant?.sku || '-'}</span>,
        },
        { key: 'quantity', header: t('Qty'), align: 'center', cell: (item) => <span className={styles.numeric}>{item.quantity}</span> },
        {
            key: 'price',
            header: t('Price'),
            align: 'right',
            cell: (item) => <span className={styles.price}>{formatVnd(Number(item.unit_price))}</span>,
        },
        {
            key: 'subtotal',
            header: t('Subtotal'),
            align: 'right',
            cell: (item) => <span className={styles.price}>{formatVnd(Number(item.total_price))}</span>,
        },
    ];

    const confirmOrder = () => {
        router.put(`/seller/orders/${order.order_id}/status`, { status: 'processing' }, { preserveScroll: true });
    };

    const cancelOrder = () => {
        setCancelProcessing(true);

        router.put(
            `/seller/orders/${order.order_id}/status`,
            { status: 'cancelled', note: cancelReason.trim() || undefined },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setCancelOpen(false);
                    setCancelReason('');
                },
                onFinish: () => setCancelProcessing(false),
            },
        );
    };

    const scrollToShipment = () => {
        document.getElementById('seller-shipment')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    const submitHandover = () => {
        router.post(
            `/seller/orders/${order.order_id}/shipment`,
            { shipping_provider: provider, provider_name: providerName, tracking_number: tracking },
            { preserveScroll: true },
        );
    };

    const submitShippingStatus = () => {
        if (!shippingStatus) {
            return;
        }

        router.patch(`/seller/orders/${order.order_id}/shipment`, { status: shippingStatus }, { preserveScroll: true });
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

    const submitTracking = (event: FormEvent) => {
        event.preventDefault();

        trackingForm.patch(`/seller/orders/${order.order_id}/shipment/tracking`, {
            preserveScroll: true,
            onSuccess: () => setEditingTracking(false),
        });
    };

    return (
        <WorkspaceLayout>
            <Head title={`${t('Order')} #${order.order_number}`} />

            <Header
                title={`${t('Order')} #${order.order_number}`}
                breadcrumbs={[
                    { label: t('Seller Dashboard'), href: '/seller/dashboard' },
                    { label: t('Orders'), href: '/seller/orders' },
                    { label: t('Details'), href: `/seller/orders/${order.order_id}`, active: true },
                ]}
            />

            <div className={styles.orderGrid}>
                <div className={styles.stack}>
                    <Card variant="flat" padding="md">
                        <div className={styles.panelBody}>
                            <div className={styles.sectionHead}>
                                <h2 className={styles.sectionTitle}>
                                    <User aria-hidden="true" className={styles.sectionIcon} />
                                    {t('Customer Information')}
                                </h2>
                                <StatusBadge status={order.status} type="order" />
                            </div>
                            <dl className={styles.detailList}>
                                <div className={styles.detailLine}>
                                    <dt>{t('Name')}</dt>
                                    <dd className={styles.detailValue}>{customerName || '-'}</dd>
                                </div>
                                {order.customer?.email && (
                                    <div className={styles.detailLine}>
                                        <dt>{t('Email')}</dt>
                                        <dd className={styles.detailValue}>{order.customer.email}</dd>
                                    </div>
                                )}
                                {order.customer?.phone_number && (
                                    <div className={styles.detailLine}>
                                        <dt>{t('Phone number')}</dt>
                                        <dd className={styles.detailValue}>{order.customer.phone_number}</dd>
                                    </div>
                                )}
                            </dl>
                        </div>
                    </Card>

                    <Card variant="flat" padding="md">
                        <div className={styles.panelBody}>
                            <div className={styles.sectionHead}>
                                <h2 className={styles.sectionTitle}>
                                    <MapPin aria-hidden="true" className={styles.sectionIcon} />
                                    {t('Shipping Address')}
                                </h2>
                            </div>
                            {shipping_address ? (
                                <dl className={styles.detailList}>
                                    <div className={styles.detailLine}>
                                        <dt>{t('Recipient')}</dt>
                                        <dd className={styles.detailValue}>{shipping_address.name || '-'}</dd>
                                    </div>
                                    <div className={styles.detailLine}>
                                        <dt>{t('Address')}</dt>
                                        <dd className={styles.detailValue}>{shipping_address.full_address || '-'}</dd>
                                    </div>
                                    {shipping_address.phone && (
                                        <div className={styles.detailLine}>
                                            <dt>{t('Phone number')}</dt>
                                            <dd className={styles.detailValue}>
                                                <span className={styles.valueWithAction}>
                                                    <span>{shipping_address.phone}</span>
                                                    <CopyButton value={shipping_address.phone} label={t('Copy phone number')} />
                                                </span>
                                            </dd>
                                        </div>
                                    )}
                                    {shipping_address.postal_code && (
                                        <div className={styles.detailLine}>
                                            <dt>{t('Postal code')}</dt>
                                            <dd className={styles.detailValue}>{shipping_address.postal_code}</dd>
                                        </div>
                                    )}
                                </dl>
                            ) : (
                                <p className={styles.cellMeta}>{t('No shipping address')}</p>
                            )}
                        </div>
                    </Card>

                    <Card variant="flat" padding="md">
                        <div className={styles.panelBody}>
                            <div className={styles.sectionHead}>
                                <h2 className={styles.sectionTitle}>
                                    <Package aria-hidden="true" className={styles.sectionIcon} />
                                    {t('Products')}
                                </h2>
                            </div>
                            <Table columns={columns} data={itemRows} rowKey="order_item_id" empty={t('No products found')} />
                        </div>
                    </Card>

                    {(order.statusEvents ?? []).length > 0 && (
                        <Card variant="flat" padding="md">
                            <div className={styles.panelBody}>
                                <div className={styles.sectionHead}>
                                    <h2 className={styles.sectionTitle}>
                                        <Receipt aria-hidden="true" className={styles.sectionIcon} />
                                        {t('Order History')}
                                    </h2>
                                </div>
                                <ul className={styles.historyList}>
                                    {(order.statusEvents ?? []).map((entry) => (
                                        <li key={entry.id} className={styles.historyItem}>
                                            <StatusBadge status={entry.to_status} type="order" />
                                            <span className={styles.historyTime}>{formatDateTime(entry.created_at)}</span>
                                            {entry.note && <span className={styles.cellMeta}>{entry.note}</span>}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        </Card>
                    )}
                </div>

                <div className={styles.stack}>
                    <Card variant="flat" padding="md">
                        <div className={styles.panelBody}>
                            <div className={styles.sectionHead}>
                                <h2 className={styles.sectionTitle}>
                                    <CheckCircle2 aria-hidden="true" className={styles.sectionIcon} />
                                    {t('What to do next')}
                                </h2>
                                <StatusBadge status={order.status} type="order" />
                            </div>
                            <p className={styles.cellTitle}>{nextStep.title}</p>
                            <p className={styles.cellMeta}>{nextStep.description}</p>
                            <div className={styles.statusForm}>
                                {canConfirm && (
                                    <Button type="button" variant="primary" onClick={confirmOrder}>
                                        {t('Confirm order')}
                                    </Button>
                                )}
                                {['processing', 'pending_assignment'].includes(order.status) && canHandover && (
                                    <Button type="button" variant="primary" onClick={scrollToShipment}>
                                        {t('Go to handover')}
                                    </Button>
                                )}
                                {['assigned_to_shipper', 'delivering'].includes(order.status) && (
                                    <Button type="button" variant="primary" onClick={scrollToShipment}>
                                        {t('Go to shipment')}
                                    </Button>
                                )}
                                {canCancel && (
                                    <Button type="button" variant="destructive" onClick={() => setCancelOpen(true)}>
                                        {t('Cancel order')}
                                    </Button>
                                )}
                            </div>
                            {errors.status && <p className={styles.cellMeta}>{errors.status}</p>}
                        </div>
                    </Card>

                    <Card variant="flat" padding="md">
                        <div className={styles.panelBody}>
                            <div className={styles.sectionHead}>
                                <h2 className={styles.sectionTitle}>
                                    <CreditCard aria-hidden="true" className={styles.sectionIcon} />
                                    {t('Payment Summary')}
                                </h2>
                            </div>
                            <dl className={styles.detailList}>
                                <div className={styles.detailLine}>
                                    <dt>{t('Shipping Fee')}</dt>
                                    <dd className={styles.detailValue}>{formatVnd(Number(order.shipping_fee))}</dd>
                                </div>
                            </dl>
                            <div className={styles.totalRow}>
                                <span className={styles.totalLabel}>{t('Total Amount')}</span>
                                <span className={styles.totalValue}>{formatVnd(Number(order.total_amount))}</span>
                            </div>
                        </div>
                    </Card>

                    <Card variant="flat" padding="md" id="seller-shipment">
                        <div className={styles.panelBody}>
                            <div className={styles.sectionHead}>
                                <h2 className={styles.sectionTitle}>
                                    <Truck aria-hidden="true" className={styles.sectionIcon} />
                                    {t('Shipment')}
                                </h2>
                            </div>

                            {!shipping && canHandover && (
                                <p className={styles.cellMeta}>
                                    {t('Create the shipment with the carrier yourself, then paste the tracking number below.')}
                                </p>
                            )}

                            {shipping ? (
                                <div className={styles.stack}>
                                    <dl className={styles.detailList}>
                                        <div className={styles.detailLine}>
                                            <dt>{t('Carrier')}</dt>
                                            <dd className={styles.detailValue}>{shipping.provider_label}</dd>
                                        </div>
                                        <div className={styles.detailLine}>
                                            <dt>{t('Tracking number')}</dt>
                                            <dd className={styles.detailValue}>
                                                <span className={styles.valueWithAction}>
                                                    <span>{shipping.tracking_number}</span>
                                                    <CopyButton value={shipping.tracking_number} label={t('Copy tracking number')} />
                                                </span>
                                            </dd>
                                        </div>
                                        <div className={styles.detailLine}>
                                            <dt>{t('Status')}</dt>
                                            <dd className={styles.detailValue}>{shipping.status_label}</dd>
                                        </div>
                                    </dl>

                                    <div className={styles.statusForm}>
                                        {shipping.tracking_url && (
                                            <Button variant="secondary" size="sm" asChild>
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
                                        <form className={styles.stack} onSubmit={submitTracking}>
                                            <FormField
                                                label={t('Carrier')}
                                                htmlFor="seller-tracking-carrier"
                                                error={trackingForm.errors.shipping_provider}
                                            >
                                                <Select
                                                    id="seller-tracking-carrier"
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
                                                    htmlFor="seller-tracking-carrier-name"
                                                    error={trackingForm.errors.provider_name}
                                                >
                                                    <Input
                                                        id="seller-tracking-carrier-name"
                                                        value={trackingForm.data.provider_name}
                                                        onChange={(event) => trackingForm.setData('provider_name', event.target.value)}
                                                    />
                                                </FormField>
                                            )}
                                            <FormField
                                                label={t('Tracking number')}
                                                htmlFor="seller-tracking-number"
                                                error={trackingForm.errors.tracking_number}
                                            >
                                                <Input
                                                    id="seller-tracking-number"
                                                    value={trackingForm.data.tracking_number}
                                                    onChange={(event) => trackingForm.setData('tracking_number', event.target.value)}
                                                    placeholder={t('e.g. JNT123456789')}
                                                />
                                            </FormField>
                                            <div className={styles.statusForm}>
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
                                        <div className={styles.statusForm}>
                                            <div className={styles.statusField}>
                                                <Select
                                                    value={shippingStatus}
                                                    onChange={(event) => setShippingStatus(event.target.value)}
                                                    aria-label={t('Shipping status')}
                                                >
                                                    <option value="">{t('Update shipping status')}</option>
                                                    {nextShippingStatuses.map((value) => (
                                                        <option key={value} value={value}>
                                                            {SHIPPING_LABELS[value] ?? value}
                                                        </option>
                                                    ))}
                                                </Select>
                                            </div>
                                            <Button type="button" variant="primary" onClick={submitShippingStatus}>
                                                {t('Update')}
                                            </Button>
                                        </div>
                                    )}

                                    {shipping.history.length > 0 && (
                                        <ul className={styles.historyList}>
                                            {shipping.history.map((entry, index) => (
                                                <li key={`${entry.status}-${index}`} className={styles.historyItem}>
                                                    <span className={styles.cellTitle}>{entry.label}</span>
                                                    <span className={styles.historyTime}>{formatDateTime(entry.at)}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </div>
                            ) : canHandover ? (
                                <div className={styles.stack}>
                                    <FormField label={t('Carrier')} htmlFor="seller-carrier">
                                        <Select id="seller-carrier" value={provider} onChange={(event) => setProvider(event.target.value)}>
                                            {Object.entries(providers).map(([value, label]) => (
                                                <option key={value} value={value}>
                                                    {label}
                                                </option>
                                            ))}
                                        </Select>
                                    </FormField>
                                    {provider === 'other' && (
                                        <FormField label={t('Carrier name')} htmlFor="seller-carrier-name" error={errors.provider_name}>
                                            <Input
                                                id="seller-carrier-name"
                                                value={providerName}
                                                onChange={(event) => setProviderName(event.target.value)}
                                            />
                                        </FormField>
                                    )}
                                    <FormField label={t('Tracking number')} htmlFor="seller-tracking" error={errors.tracking_number}>
                                        <Input
                                            id="seller-tracking"
                                            value={tracking}
                                            onChange={(event) => setTracking(event.target.value)}
                                            placeholder={t('e.g. JNT123456789')}
                                        />
                                    </FormField>
                                    <Button type="button" variant="primary" onClick={submitHandover}>
                                        {t('Hand over to carrier')}
                                    </Button>
                                </div>
                            ) : (
                                <p className={styles.cellMeta}>{t('Current status cannot be handed over.')}</p>
                            )}
                        </div>
                    </Card>
                </div>
            </div>

            <Dialog
                open={cancelOpen}
                onOpenChange={setCancelOpen}
                title={t('Cancel this order?')}
                description={t('Cancelled orders cannot be restored.')}
                size="md"
                footer={
                    <div className={styles.statusForm}>
                        <Button variant="secondary" onClick={() => setCancelOpen(false)} disabled={cancelProcessing}>
                            {t('Keep order')}
                        </Button>
                        <Button variant="destructive" loading={cancelProcessing} onClick={cancelOrder}>
                            {t('Cancel order')}
                        </Button>
                    </div>
                }
            >
                <FormField label={t('Reason (optional)')} htmlFor="seller-cancel-reason">
                    <Textarea
                        id="seller-cancel-reason"
                        value={cancelReason}
                        onChange={(event) => setCancelReason(event.target.value)}
                        rows={3}
                        maxLength={500}
                        placeholder={t('e.g. The item is out of stock.')}
                    />
                </FormField>
            </Dialog>
        </WorkspaceLayout>
    );
}
