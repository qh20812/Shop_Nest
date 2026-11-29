import { Head, Link, router, usePage } from '@inertiajs/react';

import type { ProductCardData, ProductList } from '@/components/commerce/ProductBrowser';
import { ProductGrid } from '@/components/commerce/ProductGrid';
import { PageContainer } from '@/components/layout/PageContainer';
import { StorefrontLayout } from '@/components/layout/StorefrontLayout';
import { Breadcrumbs } from '@/components/ui/breadcrumbs';
import { Button } from '@/components/ui/button';
import Pagination from '@/components/ui/pagination';
import { Heading, Text } from '@/components/ui/typography';
import { useMoney } from '@/hooks/useMoney';
import { useTranslation } from '@/lib/i18n';
import { formatPromotionDate, promotionConditionList, promotionTypeLabel, promotionValueText, type PromotionSummary } from '@/lib/promotion';
import type { ProductCardModel } from '@/types/commerce';

import styles from './Promotions.module.css';

type PromotionDetail = PromotionSummary & {
    terms_and_conditions: string | null;
};

interface PromotionShowProps extends Record<string, unknown> {
    promotion: PromotionDetail;
    categories: PromotionSummary['categories'];
    products: ProductList | null;
}

function toCard(product: ProductCardData): ProductCardModel {
    return {
        id: product.id,
        slug: String(product.id),
        name: product.name,
        image: product.image || '/image/default-product.png',
        imageAlt: product.name,
        shopName: '',
        price: product.currentPrice ?? 0,
        compareAt: product.originalPrice ?? undefined,
        rating: product.rating ?? undefined,
        reviewCount: product.ratingCount ?? 0,
        badges: product.isSale ? ['sale'] : product.isNew ? ['new'] : undefined,
        stock: 'in',
    };
}

export default function PromotionShow() {
    const { promotion, categories, products } = usePage<PromotionShowProps>().props;
    const { t, locale } = useTranslation();
    const { money } = useMoney();

    const conditions = promotionConditionList(promotion, money, t, locale, false);
    const endDate = formatPromotionDate(promotion.end_date, locale);
    const productCards = (products?.data ?? []).map(toCard);
    const appliesToAllText = t('Applies to all products');
    const productCountText = t('Applies to :count products', { count: promotion.products_count });

    const breadcrumbs = [{ label: t('Market'), href: '/' }, { label: t('Promotions'), href: '/promotion' }, { label: promotion.name }];

    return (
        <StorefrontLayout compactFooter>
            <Head title={promotion.name}>{promotion.description && <meta name="description" content={promotion.description} />}</Head>

            <PageContainer className={styles.detailPage}>
                <Breadcrumbs items={breadcrumbs} as="div" />

                <header className={styles.detailHero}>
                    <div className={styles.detailHeroGrid}>
                        <div className={styles.detailValueBlock}>
                            <span className={styles.detailType}>{promotionTypeLabel(promotion.type, t)}</span>
                            <strong className={styles.detailValue}>{promotionValueText(promotion, money, t, locale)}</strong>
                        </div>

                        <div className={styles.detailCopy}>
                            <Heading level={1} size="headline-1">
                                {promotion.name}
                            </Heading>

                            {promotion.description && (
                                <Text size="body-md" tone="muted" className={styles.detailDescription}>
                                    {promotion.description}
                                </Text>
                            )}

                            {(endDate || promotion.first_time_customer_only) && (
                                <div className={styles.detailMeta}>
                                    {endDate && <span>{t('Valid until :date', { date: endDate })}</span>}
                                    {promotion.first_time_customer_only && <span>{t('New customers only')}</span>}
                                </div>
                            )}

                            <div className={styles.detailActions}>
                                <Button asChild size="md">
                                    <Link href={promotion.cta_url}>{t('Shop now')}</Link>
                                </Button>
                                <Link href="/promotion" className={styles.backLink}>
                                    {t('Back to promotions')}
                                </Link>
                            </div>
                        </div>
                    </div>
                </header>

                <div className={styles.detailGrid}>
                    <section className={styles.detailSection} aria-labelledby="promotion-conditions">
                        <h2 id="promotion-conditions" className={styles.detailSectionTitle}>
                            {t('Promotion conditions')}
                        </h2>

                        {conditions.length > 0 ? (
                            <ul className={styles.conditionList}>
                                {conditions.map((condition) => (
                                    <li key={condition} className={styles.conditionValue}>
                                        {condition}
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className={styles.scopeNote}>{t('No extra conditions.')}</p>
                        )}
                    </section>

                    <section className={styles.detailSection} aria-labelledby="promotion-scope">
                        <h2 id="promotion-scope" className={styles.detailSectionTitle}>
                            {t('Applies to')}
                        </h2>

                        {categories.length > 0 ? (
                            <div className={styles.categoryList}>
                                {categories.map((category) => (
                                    <Link key={category.id} href={category.url} className={styles.categoryChip}>
                                        {category.name}
                                    </Link>
                                ))}
                            </div>
                        ) : (
                            <p className={styles.scopeNote}>{appliesToAllText}</p>
                        )}

                        {promotion.products_count > 0 && <p className={styles.scopeNote}>{productCountText}</p>}
                    </section>
                </div>

                {productCards.length > 0 && (
                    <section className={styles.productSection} aria-labelledby="promotion-products">
                        <h2 id="promotion-products" className={styles.detailSectionTitle}>
                            {t('Products in this promotion')}
                        </h2>

                        <ProductGrid products={productCards} columns={4} className={styles.productGrid} />

                        {products && (
                            <Pagination
                                className={styles.pagination}
                                page={products.current_page}
                                pageCount={products.last_page}
                                total={products.total}
                                pageSize={products.per_page}
                                onPageChange={(page) =>
                                    router.get(`/promotion/${promotion.id}`, page > 1 ? { page } : {}, { preserveScroll: true, preserveState: true })
                                }
                            />
                        )}
                    </section>
                )}

                {promotion.terms_and_conditions && (
                    <section className={styles.detailSection} aria-labelledby="promotion-terms">
                        <h2 id="promotion-terms" className={styles.detailSectionTitle}>
                            {t('Terms and conditions')}
                        </h2>
                        <p className={styles.terms}>{promotion.terms_and_conditions}</p>
                    </section>
                )}
            </PageContainer>
        </StorefrontLayout>
    );
}
