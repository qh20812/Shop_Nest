export type PromotionType = 'percentage' | 'fixed_amount' | 'free_shipping' | 'buy_x_get_y';

export type PromotionCategory = {
    id: number;
    name: string;
    slug: string;
    url: string;
};

export type PromotionSummary = {
    id: number;
    name: string;
    description: string | null;
    type: PromotionType;
    value: number;
    min_order_amount: number | null;
    max_discount_amount: number | null;
    start_date: string | null;
    end_date: string | null;
    first_time_customer_only: boolean;
    per_customer_limit: number | null;
    products_count: number;
    categories_count: number;
    categories: PromotionCategory[];
    cta_url: string;
    url: string;
};

export type Translate = (key: string, replacements?: Record<string, string | number>) => string;
export type MoneyFormatter = (value: number | null | undefined) => string;

export function promotionTypeLabel(type: PromotionType, t: Translate): string {
    switch (type) {
        case 'fixed_amount':
            return t('Fixed amount discount');
        case 'free_shipping':
            return t('Free shipping');
        case 'buy_x_get_y':
            return t('Buy X Get Y');
        case 'percentage':
        default:
            return t('Percentage discount');
    }
}

export function promotionValueText(promotion: PromotionSummary, money: MoneyFormatter, t: Translate, locale: string): string {
    switch (promotion.type) {
        case 'fixed_amount':
            return money(promotion.value);
        case 'free_shipping':
            return t('Free');
        case 'buy_x_get_y':
            return t('Buy X Get Y');
        case 'percentage':
        default: {
            const formatted = new Intl.NumberFormat(locale === 'vi' ? 'vi-VN' : 'en-US', {
                maximumFractionDigits: 1,
            }).format(promotion.value);

            return `${formatted}%`;
        }
    }
}

export function formatPromotionDate(value: string | null, locale: string): string {
    if (!value) {
        return '';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return date.toLocaleDateString(locale === 'vi' ? 'vi-VN' : 'en-GB');
}

export function promotionConditionList(
    promotion: PromotionSummary,
    money: MoneyFormatter,
    t: Translate,
    locale: string,
    includeDates = true,
): string[] {
    const conditions: string[] = [];

    if (promotion.min_order_amount && promotion.min_order_amount > 0) {
        conditions.push(t('Minimum order :amount', { amount: money(promotion.min_order_amount) }));
    }

    if (promotion.max_discount_amount && promotion.max_discount_amount > 0) {
        conditions.push(t('Up to :amount', { amount: money(promotion.max_discount_amount) }));
    }

    if (promotion.first_time_customer_only) {
        conditions.push(t('New customers only'));
    }

    if (promotion.per_customer_limit && promotion.per_customer_limit > 0) {
        conditions.push(t('Up to :count uses per customer', { count: promotion.per_customer_limit }));
    }

    if (promotion.products_count > 0) {
        conditions.push(t('Applies to :count products', { count: promotion.products_count }));
    } else if (promotion.categories_count > 0) {
        conditions.push(t('Applies to :count categories', { count: promotion.categories_count }));
    }

    if (includeDates && promotion.end_date) {
        const end = formatPromotionDate(promotion.end_date, locale);

        if (end) {
            conditions.push(t('Valid until :date', { date: end }));
        }
    }

    return conditions;
}
