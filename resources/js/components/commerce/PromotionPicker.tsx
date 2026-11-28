import { ChevronDown } from 'lucide-react';
import * as React from 'react';

import { useMoney } from '@/hooks/useMoney';
import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';

import styles from './commerce.module.css';

export type PromotionOption = {
    id: number;
    name: string;
    description?: string | null;
    type: number;
    value: number;
    min_order_amount?: number | null;
    max_discount_amount?: number | null;
    end_date?: string | null;
    discount: number;
    eligible: boolean;
    reason?: string | null;
};

export type AppliedPromotion = {
    id: number;
    name: string;
    code?: string | null;
    discount: number;
    auto_applied?: boolean;
};

type PromotionPickerProps = {
    options: PromotionOption[];
    ineligible?: PromotionOption[];
    applied?: AppliedPromotion | null;
    applyingId?: number | null;
    error?: string | null;
    onSelect: (option: PromotionOption) => void;
    onRemove?: () => void;
    codeSlot?: React.ReactNode;
    className?: string;
};

export function PromotionPicker({
    options,
    ineligible = [],
    applied,
    applyingId = null,
    error,
    onSelect,
    onRemove,
    codeSlot,
    className,
}: PromotionPickerProps) {
    const { t, locale } = useTranslation();
    const { money } = useMoney();
    const groupName = React.useId();
    const dateLocale = locale === 'vi' ? 'vi-VN' : 'en-GB';
    const numberLocale = locale === 'vi' ? 'vi-VN' : 'en-US';

    const formatDate = (value: string): string => {
        const date = new Date(value);

        if (Number.isNaN(date.getTime())) {
            return '';
        }

        return date.toLocaleDateString(dateLocale);
    };

    const valueText = (option: PromotionOption): string => {
        if (option.type === 1) {
            return t(':value% off', {
                value: new Intl.NumberFormat(numberLocale, { maximumFractionDigits: 1 }).format(option.value),
            });
        }

        if (option.type === 2) {
            const amount = option.eligible && option.discount > 0 ? option.discount : option.value;

            return t(':amount off', { amount: money(amount) });
        }

        if (option.type === 3) {
            return t('Free shipping');
        }

        return t('Discount');
    };

    const conditionText = (option: PromotionOption): string => {
        const parts: string[] = [];

        if (option.min_order_amount && option.min_order_amount > 0) {
            parts.push(t('Minimum order :amount', { amount: money(option.min_order_amount) }));
        }

        if (option.end_date) {
            const date = formatDate(option.end_date);

            if (date) {
                parts.push(t('Valid until :date', { date }));
            }
        }

        return parts.join(', ');
    };

    const reasonText = (option: PromotionOption): string => {
        switch (option.reason) {
            case 'min_order':
                return t('Minimum order :amount', { amount: money(option.min_order_amount ?? 0) });
            case 'expired':
                return t('Expired');
            case 'upcoming':
                return t('Not started yet');
            case 'usage_limit':
                return t('Usage limit reached');
            case 'per_customer':
                return t('Already used');
            case 'first_time':
                return t('New customers only');
            case 'no_matching_items':
                return t('Does not apply to items in this order');
            case 'budget':
                return t('Promotion budget exhausted');
            default:
                return t('Not available');
        }
    };

    const bestId = options[0]?.id;
    const appliedIsBest = applied !== undefined && applied !== null && applied.id === bestId;
    const appliedInList = applied !== undefined && applied !== null && options.some((option) => option.id === applied.id);
    const isBusy = applyingId !== null;
    const emptyLabel = t('No offers apply to this order');

    return (
        <div className={cx(styles.promotionPicker, className)}>
            {applied ? (
                <div className={styles.promotionToolbar}>
                    {appliedInList ? (
                        <span className={styles.promotionToolbarText}>{appliedIsBest ? t('The best offer is applied') : ''}</span>
                    ) : (
                        <span className={styles.promotionToolbarText}>
                            {applied.name}
                            {applied.code ? `, ${applied.code}` : ''}
                            {applied.discount > 0 ? `, ${t('You save :amount', { amount: money(applied.discount) })}` : ''}
                        </span>
                    )}
                    {onRemove ? (
                        <button type="button" className={styles.promotionToolbarAction} onClick={onRemove} disabled={isBusy}>
                            {t('Remove promotion')}
                        </button>
                    ) : null}
                </div>
            ) : null}

            {error ? (
                <p role="alert" className={styles.promotionError}>
                    {error}
                </p>
            ) : null}

            {options.length > 0 ? (
                <div role="radiogroup" aria-label={t('Promotions')} aria-busy={isBusy} className={styles.promotionList}>
                    {options.map((option) => {
                        const checked = applied?.id === option.id;
                        const condition = conditionText(option);

                        return (
                            <label key={option.id} className={cx(styles.promotionRow, checked && styles.promotionRowActive)}>
                                <input
                                    type="radio"
                                    name={groupName}
                                    value={String(option.id)}
                                    checked={checked}
                                    onChange={() => onSelect(option)}
                                    disabled={isBusy}
                                    className={styles.promotionRadio}
                                />
                                <span className={styles.promotionRowBody}>
                                    <span className={styles.promotionRowName}>{option.name}</span>
                                    {condition ? <span className={styles.promotionRowMeta}>{condition}</span> : null}
                                    {checked ? <span className={styles.promotionRowState}>{t('Applied')}</span> : null}
                                </span>
                                <span className={styles.promotionRowValue}>
                                    <span className={styles.promotionValue}>{valueText(option)}</span>
                                    {option.type !== 2 && option.discount > 0 ? (
                                        <span className={styles.promotionSaving}>{t('You save :amount', { amount: money(option.discount) })}</span>
                                    ) : null}
                                </span>
                                {applyingId === option.id ? <span aria-hidden="true" className={styles.promotionSpinner} /> : null}
                            </label>
                        );
                    })}
                </div>
            ) : null}

            {options.length === 0 && !applied ? <p className={styles.promotionEmpty}>{emptyLabel}</p> : null}

            {ineligible.length > 0 ? (
                <details className={styles.promotionMore}>
                    <summary className={styles.promotionMoreSummary}>
                        <span>{t('Not eligible (:count)', { count: ineligible.length })}</span>
                        <ChevronDown aria-hidden="true" className={styles.promotionMoreIcon} />
                    </summary>
                    <ul className={styles.promotionIneligibleList}>
                        {ineligible.map((option) => (
                            <li key={option.id} className={styles.promotionIneligibleRow}>
                                <span className={styles.promotionRowBody}>
                                    <span className={styles.promotionRowName}>{option.name}</span>
                                    <span className={styles.promotionRowMeta}>{reasonText(option)}</span>
                                </span>
                                <span className={styles.promotionValueMuted}>{valueText(option)}</span>
                            </li>
                        ))}
                    </ul>
                </details>
            ) : null}

            {codeSlot ? (
                <details className={styles.promotionCode}>
                    <summary className={styles.promotionCodeSummary}>{t('Have a private code?')}</summary>
                    <div className={styles.promotionCodeBody}>{codeSlot}</div>
                </details>
            ) : null}
        </div>
    );
}

export default PromotionPicker;
