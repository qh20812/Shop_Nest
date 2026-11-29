import { Link } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { useMoney } from '@/hooks/useMoney';
import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';
import { formatPromotionDate, promotionConditionList, promotionTypeLabel, promotionValueText, type PromotionSummary } from '@/lib/promotion';

import styles from './promotion-board.module.css';

type PromotionBoardProps = {
    promotions: PromotionSummary[];
    className?: string;
};

export function PromotionBoard({ promotions, className }: PromotionBoardProps) {
    const { t, locale } = useTranslation();
    const { money } = useMoney();

    return (
        <div className={cx(styles.board, className)}>
            {promotions.map((promotion) => {
                const conditions = promotionConditionList(promotion, money, t, locale, false);
                const endDate = formatPromotionDate(promotion.end_date, locale);

                return (
                    <article key={promotion.id} className={styles.row}>
                        <div className={styles.valueBlock}>
                            <span className={styles.type}>{promotionTypeLabel(promotion.type, t)}</span>
                            <strong className={styles.value}>{promotionValueText(promotion, money, t, locale)}</strong>
                        </div>

                        <div className={styles.body}>
                            <h2 className={styles.name}>
                                <Link href={promotion.url}>{promotion.name}</Link>
                            </h2>

                            {promotion.description && <p className={styles.description}>{promotion.description}</p>}

                            {conditions.length > 0 && (
                                <ul className={styles.conditions}>
                                    {conditions.map((condition) => (
                                        <li key={condition}>{condition}</li>
                                    ))}
                                </ul>
                            )}
                        </div>

                        <div className={styles.side}>
                            {endDate && <span className={styles.expiry}>{t('Valid until :date', { date: endDate })}</span>}

                            <div className={styles.actions}>
                                <Button asChild variant="secondary" size="sm">
                                    <Link href={promotion.cta_url}>{t('Shop now')}</Link>
                                </Button>
                                <Link href={promotion.url} className={styles.detailLink}>
                                    {t('Details')}
                                </Link>
                            </div>
                        </div>
                    </article>
                );
            })}
        </div>
    );
}

export type { PromotionBoardProps };
export default PromotionBoard;
