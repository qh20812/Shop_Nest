import { useTranslation } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';

import { Checkbox } from '@/components/ui/checkbox';
import { IconButton } from '@/components/ui/icon-button';
import { useMoney } from '@/hooks/useMoney';
import { cx } from '@/lib/cx';

import { Price } from './Price';
import { QuantityStepper } from './QuantityStepper';
import styles from './commerce.module.css';

type CartLineItem = {
    id: number | string;
    name: string;
    image: string;
    imageAlt?: string;
    href?: string;
    shopName?: string;
    variant?: string;
    price: number;
    compareAt?: number;
    quantity: number;
    maxQuantity: number;
};

type CartLineProps = {
    item: CartLineItem;
    selected: boolean;
    unavailable?: boolean;
    disabled?: boolean;
    onSelect: (selected: boolean) => void;
    onQuantityChange: (quantity: number) => void;
    onRemove: () => void;
    className?: string;
};

export function CartLine({ item, selected, unavailable = false, disabled = false, onSelect, onQuantityChange, onRemove, className }: CartLineProps) {
    const { t } = useTranslation();
    const { money } = useMoney();
    const total = item.price * item.quantity;
    const outOfStock = !unavailable && item.maxQuantity <= 0;
    const atLimit = !unavailable && !outOfStock && item.quantity >= item.maxQuantity;
    const stockLocked = disabled || unavailable || outOfStock;

    return (
        <article className={cx(styles.cartLine, className)} data-selected={selected ? 'true' : undefined}>
            <div className={styles.cartLineCheck}>
                <Checkbox
                    checked={selected}
                    onCheckedChange={(checked) => onSelect(checked === true)}
                    aria-label={t('Select :name to remove', { name: item.name })}
                    disabled={disabled}
                />
            </div>

            <div className={styles.cartLineMedia}>
                <img
                    src={item.image}
                    alt={item.imageAlt ?? ''}
                    width={72}
                    height={72}
                    decoding="async"
                    onError={(event) => {
                        event.currentTarget.src = '/image/default-product.png';
                    }}
                    className={styles.cartLineImage}
                />
            </div>

            <div className={styles.cartLineBody}>
                <div className={styles.cartLineMeta}>
                    {item.shopName ? <span className={styles.cartLineShop}>{item.shopName}</span> : null}
                    {item.variant ? <span className={styles.cartLineVariant}>{item.variant}</span> : null}
                </div>

                {item.href && !unavailable ? (
                    <Link href={item.href} className={styles.cartLineTitle}>
                        {item.name}
                    </Link>
                ) : (
                    <span className={styles.cartLineTitle}>{item.name}</span>
                )}

                <div className={styles.cartLinePrice}>
                    <Price value={item.price} compareAt={item.compareAt} size="sm" tone="ink" showDiscount={false} />
                </div>

                {unavailable ? (
                    <p className={styles.cartLineNote} data-tone="danger">
                        {t('This product is no longer available')}
                    </p>
                ) : outOfStock ? (
                    <p className={styles.cartLineNote} data-tone="danger">
                        {t('Out of stock')}
                    </p>
                ) : atLimit ? (
                    <p className={styles.cartLineNote}>{t('Only :count remaining', { count: item.maxQuantity })}</p>
                ) : null}
            </div>

            <div className={styles.cartLineFoot}>
                <QuantityStepper
                    value={item.quantity}
                    min={1}
                    max={Math.max(item.maxQuantity, item.quantity)}
                    onChange={onQuantityChange}
                    size="sm"
                    disabled={stockLocked}
                    className={styles.cartLineQty}
                />
                <span className={styles.cartLineTotal}>
                    <span className="sn-visually-hidden">{t('Line total')}</span>
                    {money(total)}
                </span>
                <IconButton
                    label={`${t('Remove')} ${item.name}`}
                    size="sm"
                    variant="ghost"
                    className={styles.cartLineRemove}
                    disabled={disabled}
                    onClick={onRemove}
                >
                    <Trash2 aria-hidden="true" />
                </IconButton>
            </div>
        </article>
    );
}

export type { CartLineItem, CartLineProps };
export default CartLine;
