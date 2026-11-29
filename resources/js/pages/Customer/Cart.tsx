import { Head, Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import { Save, ShoppingBag } from 'lucide-react';
import * as React from 'react';

import { CartLine } from '@/components/commerce/CartLine';
import { OrderSummary } from '@/components/commerce/OrderSummary';
import { PromoField } from '@/components/commerce/PromoField';
import { ConfirmDialog } from '@/components/feedback/ConfirmDialog';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { StorefrontLayout } from '@/components/layout/StorefrontLayout';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useToast } from '@/components/ui/toast';
import { Heading, Text } from '@/components/ui/typography';
import { useTranslation } from '@/lib/i18n';

import styles from './Cart.module.css';

interface CartItem {
    cart_item_id: number;
    variant_id: number;
    quantity: number;
    price: number;
    discount_price?: number | null;
    subtotal: number;
    variant: {
        variant_id: number;
        sku: string;
        price: number;
        discount_price?: number | null;
        stock_quantity: number;
        available_quantity: number;
        reserved_quantity: number;
        product: {
            product_id: number;
            name: string;
            images?: Array<{ image_url: string }>;
        } | null;
    };
}

interface Promotion {
    promotion_id: number;
    code: string;
    type: number;
    value: number;
    min_order_amount?: number;
    max_discount_amount?: number;
}

interface Totals {
    subtotal: number;
    discount: number;
    total: number;
}

interface PageProps {
    cartItems: CartItem[];
    totals: Totals;
    promotion: Promotion | null;
    [key: string]: unknown;
}

function normalizeImage(src?: string | null): string {
    if (!src) return '/image/default-product.png';
    if (/^https?:\/\//.test(src) || src.startsWith('/')) return src;
    return `/storage/${src}`;
}

export default function Cart() {
    const { cartItems, totals, promotion } = usePage<PageProps>().props;
    const { t } = useTranslation();
    const { success, error: showError } = useToast();
    const initialized = React.useRef(false);
    const [selectedItems, setSelectedItems] = React.useState<number[]>([]);
    const [quantities, setQuantities] = React.useState<Record<number, number>>(
        cartItems.reduce<Record<number, number>>((acc, item) => {
            acc[item.cart_item_id] = item.quantity;
            return acc;
        }, {}),
    );
    const [couponCode, setCouponCode] = React.useState('');
    const [promoError, setPromoError] = React.useState<string | null>(null);
    const [applyingPromo, setApplyingPromo] = React.useState(false);
    const [updating, setUpdating] = React.useState(false);
    const [checkingOut, setCheckingOut] = React.useState(false);
    const [pendingDelete, setPendingDelete] = React.useState<number[] | null>(null);
    const [deleting, setDeleting] = React.useState(false);
    const [clearOpen, setClearOpen] = React.useState(false);
    const [clearing, setClearing] = React.useState(false);

    React.useEffect(() => {
        const ids = cartItems.map((item) => item.cart_item_id);

        setSelectedItems((current) => (initialized.current ? current.filter((id) => ids.includes(id)) : []));
        initialized.current = true;
        setQuantities(
            cartItems.reduce<Record<number, number>>((acc, item) => {
                acc[item.cart_item_id] = item.quantity;
                return acc;
            }, {}),
        );
    }, [cartItems]);

    const isAllSelected = cartItems.length > 0 && selectedItems.length === cartItems.length;
    const isPartiallySelected = selectedItems.length > 0 && !isAllSelected;
    const dirtyItems = cartItems.filter((item) => (quantities[item.cart_item_id] ?? item.quantity) !== item.quantity);
    const dirtyCount = dirtyItems.length;
    const busy = updating || checkingOut;

    const handleSelectAll = (checked: boolean) => {
        setSelectedItems(checked ? cartItems.map((item) => item.cart_item_id) : []);
    };

    const handleSelectItem = (itemId: number, checked: boolean) => {
        setSelectedItems((current) => (checked ? Array.from(new Set([...current, itemId])) : current.filter((id) => id !== itemId)));
    };

    const handleQuantityChange = (itemId: number, nextQuantity: number) => {
        const item = cartItems.find((cartItem) => cartItem.cart_item_id === itemId);
        if (!item) return;

        const ceiling = item.variant.available_quantity > 0 ? item.variant.available_quantity : 1;
        const clamped = Math.max(1, Math.min(ceiling, nextQuantity));
        setQuantities((current) => ({ ...current, [itemId]: clamped }));
    };

    const saveQuantities = async (items: CartItem[]) => {
        await Promise.all(
            items.map((item) => axios.post(`/cart/update/${item.cart_item_id}`, { quantity: quantities[item.cart_item_id] ?? item.quantity })),
        );
    };

    const flushPending = async (items: CartItem[] = dirtyItems): Promise<boolean> => {
        if (items.length === 0) return true;

        try {
            await saveQuantities(items);
            return true;
        } catch {
            showError(t('Could not update cart'), t('Please try again in a moment.'));
            return false;
        }
    };

    const handleUpdateCart = async () => {
        if (dirtyItems.length === 0) return;

        setUpdating(true);

        try {
            await saveQuantities(dirtyItems);
            success(t('Cart updated'));
            router.reload();
        } catch {
            showError(t('Could not update cart'), t('Please try again in a moment.'));
        } finally {
            setUpdating(false);
        }
    };

    const handleDelete = async () => {
        if (!pendingDelete || pendingDelete.length === 0) return;

        setDeleting(true);

        try {
            const remaining = dirtyItems.filter((item) => !pendingDelete.includes(item.cart_item_id));
            if (!(await flushPending(remaining))) return;

            await Promise.all(pendingDelete.map((itemId) => axios.post(`/cart/remove/${itemId}`)));
            setPendingDelete(null);
            success(t('Item removed from cart'));
            router.reload();
        } catch {
            showError(t('Could not remove item'), t('Please try again in a moment.'));
        } finally {
            setDeleting(false);
        }
    };

    const handleClear = async () => {
        setClearing(true);

        try {
            await axios.post('/cart/clear');
            setClearOpen(false);
            success(t('Cart cleared'));
            router.reload();
        } catch {
            showError(t('Could not clear cart'), t('Please try again in a moment.'));
        } finally {
            setClearing(false);
        }
    };

    const handleCheckout = async () => {
        if (checkingOut) return;

        setCheckingOut(true);

        if (!(await flushPending())) {
            setCheckingOut(false);
            return;
        }

        router.visit('/checkout');
    };

    const promotionErrorText = (reason: string | undefined, fallback: string) => {
        switch (reason) {
            case 'min_order':
                return t('This offer needs a higher order total');
            case 'per_customer':
                return t('Already used');
            case 'usage_limit':
                return t('Usage limit reached');
            case 'first_time':
                return t('New customers only');
            case 'no_matching_items':
                return t('Does not apply to items in this order');
            case 'budget':
                return t('Promotion budget exhausted');
            case 'expired':
                return t('Expired');
            case 'upcoming':
                return t('Not started yet');
            default:
                return fallback;
        }
    };

    const handleApplyPromo = async () => {
        if (!couponCode.trim()) return;

        setApplyingPromo(true);
        setPromoError(null);

        try {
            if (!(await flushPending())) return;

            const response = await axios.post('/checkout/promotions/apply', { code: couponCode.trim() });
            if (response.data?.success === false) {
                setPromoError(promotionErrorText(response.data?.reason, t('Invalid promotion code.')));
                return;
            }

            success(t('Promotion applied'));
            setCouponCode('');
            router.reload();
        } catch (error) {
            if (axios.isAxiosError(error)) {
                const reason = (error.response?.data as { reason?: string } | undefined)?.reason;
                setPromoError(promotionErrorText(reason, t('Invalid promotion code.')));
            } else {
                setPromoError(t('Could not apply promotion code.'));
            }
        } finally {
            setApplyingPromo(false);
        }
    };

    const handleRemovePromo = async () => {
        if (!(await flushPending())) return;

        try {
            await axios.post('/checkout/promotions/remove');
            success(t('Promotion removed'));
            router.reload();
        } catch {
            showError(t('Could not remove promotion code'));
        }
    };

    if (cartItems.length === 0) {
        return (
            <StorefrontLayout compactFooter>
                <Head title={t('Cart')} />
                <PageContainer className={styles.page}>
                    <PageHeader breadcrumbs={[{ label: t('Market'), href: '/' }, { label: t('Cart') }]} title={t('Cart')} />

                    <div className={styles.empty}>
                        <ShoppingBag aria-hidden="true" className={styles.emptyIcon} />
                        <Heading level={2} className={styles.emptyTitle}>
                            {t('Your cart is empty')}
                        </Heading>
                        <Text size="body-md" tone="muted" className={styles.emptyText}>
                            {t('Pick something for your home.')}
                        </Text>
                        <div className={styles.emptyActions}>
                            <Button asChild>
                                <Link href="/">{t("Browse today's market")}</Link>
                            </Button>
                        </div>
                    </div>
                </PageContainer>
            </StorefrontLayout>
        );
    }

    return (
        <StorefrontLayout compactFooter footerClassName={styles.footerWithBar} showChatDock={false}>
            <Head title={t('Cart')} />

            <PageContainer className={styles.page}>
                <PageHeader
                    breadcrumbs={[{ label: t('Market'), href: '/' }, { label: t('Cart') }]}
                    title={t('Cart')}
                    count={t(':count products', { count: cartItems.length })}
                    actions={
                        <Button variant="ghost" size="sm" asChild>
                            <Link href="/">{t('Continue shopping')}</Link>
                        </Button>
                    }
                />

                <div className={styles.layout}>
                    <section className={styles.main} aria-label={t('Products in cart')}>
                        <div className={styles.toolbar}>
                            <Checkbox
                                checked={isAllSelected ? true : isPartiallySelected ? 'indeterminate' : false}
                                onCheckedChange={(checked) => handleSelectAll(checked === true)}
                                label={t('Select all to remove (:count items)', { count: cartItems.length })}
                            />

                            <div className={styles.toolbarEnd}>
                                {selectedItems.length > 0 && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        className={styles.dangerAction}
                                        disabled={busy}
                                        onClick={() => setPendingDelete(selectedItems)}
                                    >
                                        {t('Remove selected items')} ({selectedItems.length})
                                    </Button>
                                )}

                                {dirtyCount > 0 && (
                                    <>
                                        <span className={styles.dirtyNote}>
                                            {t('Unsaved changes')}: {dirtyCount}
                                        </span>
                                        <Button variant="outline" size="sm" leftIcon={Save} loading={updating} onClick={handleUpdateCart}>
                                            {t('Update cart')}
                                        </Button>
                                    </>
                                )}
                            </div>
                        </div>

                        <div className={styles.ledger}>
                            <div className={styles.ledgerHead} aria-hidden="true">
                                <span className={styles.ledgerHeadProduct}>{t('Product')}</span>
                                <span className={styles.ledgerHeadQty}>{t('Quantity')}</span>
                                <span className={styles.ledgerHeadTotal}>{t('Line total')}</span>
                            </div>

                            {cartItems.map((item) => {
                                const product = item.variant.product;
                                const unitPrice = item.price;
                                const compareAt = unitPrice < item.variant.price ? item.variant.price : undefined;

                                return (
                                    <CartLine
                                        key={item.cart_item_id}
                                        item={{
                                            id: item.cart_item_id,
                                            name: product?.name ?? t('Product'),
                                            image: normalizeImage(product?.images?.[0]?.image_url),
                                            href: product ? `/product/${product.product_id}` : undefined,
                                            variant: item.variant.sku,
                                            price: unitPrice,
                                            compareAt,
                                            quantity: quantities[item.cart_item_id] ?? item.quantity,
                                            maxQuantity: item.variant.available_quantity,
                                        }}
                                        selected={selectedItems.includes(item.cart_item_id)}
                                        unavailable={!product}
                                        disabled={busy}
                                        onSelect={(checked) => handleSelectItem(item.cart_item_id, checked)}
                                        onQuantityChange={(quantity) => handleQuantityChange(item.cart_item_id, quantity)}
                                        onRemove={() => setPendingDelete([item.cart_item_id])}
                                    />
                                );
                            })}
                        </div>

                        <div className={styles.ledgerFoot}>
                            <Button variant="ghost" size="sm" className={styles.dangerAction} disabled={busy} onClick={() => setClearOpen(true)}>
                                {t('Remove all items')}
                            </Button>
                        </div>
                    </section>

                    <div className={styles.aside}>
                        <OrderSummary
                            showItems={false}
                            subtotal={totals.subtotal}
                            discount={totals.discount}
                            shipping={0}
                            shippingLabel={t('Calculated at next step')}
                            total={totals.total}
                            promotion={
                                <PromoField
                                    value={couponCode}
                                    onChange={setCouponCode}
                                    onApply={handleApplyPromo}
                                    onRemove={handleRemovePromo}
                                    appliedCode={promotion?.code}
                                    appliedLabel={promotion ? t('Applied') : undefined}
                                    error={promoError}
                                    loading={applyingPromo}
                                />
                            }
                            ctaLabel={t('Checkout')}
                            onCheckout={handleCheckout}
                            loading={checkingOut}
                            mobileActionBar
                            trust={[t('Secure payment'), t('Returns per policy')]}
                        >
                            {dirtyCount > 0 ? <p className={styles.pendingNote}>{t('Totals exclude unsaved changes')}</p> : null}
                        </OrderSummary>
                    </div>
                </div>
            </PageContainer>

            <ConfirmDialog
                open={pendingDelete !== null}
                onOpenChange={(open) => {
                    if (!open) setPendingDelete(null);
                }}
                title={(pendingDelete?.length ?? 0) > 1 ? t('Remove selected items') : t('Remove this item?')}
                description={t(':count items will be removed from your cart. You can add them again later.', {
                    count: pendingDelete?.length ?? 0,
                })}
                confirmLabel={t('Remove')}
                loading={deleting}
                onConfirm={handleDelete}
            />

            <ConfirmDialog
                open={clearOpen}
                onOpenChange={setClearOpen}
                title={t('Remove all items?')}
                description={t(':count items will be removed from your cart. You can add them again later.', { count: cartItems.length })}
                confirmLabel={t('Remove all items')}
                loading={clearing}
                onConfirm={handleClear}
            />
        </StorefrontLayout>
    );
}
