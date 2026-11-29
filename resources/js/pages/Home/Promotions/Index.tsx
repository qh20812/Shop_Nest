import { Head, Link, router, usePage } from '@inertiajs/react';
import { Tag } from 'lucide-react';

import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { StorefrontLayout } from '@/components/layout/StorefrontLayout';
import { FlashSaleModule } from '@/components/storefront/FlashSaleModule';
import { PromotionBoard } from '@/components/storefront/PromotionBoard';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import Pagination from '@/components/ui/pagination';
import Select from '@/components/ui/select';
import { Tabs } from '@/components/ui/tabs';
import { useToast } from '@/components/ui/toast';
import { formatNumber } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';
import { promotionTypeLabel, type PromotionSummary, type PromotionType } from '@/lib/promotion';
import type { ProductCardModel } from '@/types/commerce';

import styles from './Promotions.module.css';

type FlashProduct = {
    id: number;
    name: string;
    image: string;
    price: number;
    oldPrice?: number | null;
    discount?: number | null;
    category?: string | null;
    brand?: string | null;
};

type FlashSale = {
    event: {
        id: number;
        name: string;
        status: string;
        start_time: string | null;
        end_time: string | null;
        banner_image: string | null;
    };
    products: FlashProduct[];
};

type PromotionList = {
    data: PromotionSummary[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

type TypeCounts = Record<'all' | PromotionType, number>;

interface PromotionsIndexProps extends Record<string, unknown> {
    flashSale: FlashSale | null;
    promotions: PromotionList;
    typeCounts: TypeCounts;
    filters: {
        type: PromotionType | null;
        sort: 'ending' | 'newest';
    };
    auth?: { user: { id: number } | null } | null;
}

const typeOrder: PromotionType[] = ['percentage', 'fixed_amount', 'free_shipping', 'buy_x_get_y'];

function toCard(product: FlashProduct): ProductCardModel {
    return {
        id: product.id,
        slug: String(product.id),
        name: product.name,
        image: product.image || '/image/default-product.png',
        imageAlt: product.name,
        shopName: '',
        price: product.price,
        compareAt: product.oldPrice ?? undefined,
        rating: undefined,
        reviewCount: 0,
        metadata: product.category ?? product.brand ?? undefined,
        badges: product.discount ? ['sale'] : undefined,
        stock: 'in',
    };
}

export default function PromotionsIndex() {
    const { flashSale, promotions, typeCounts, filters, auth } = usePage<PromotionsIndexProps>().props;
    const { t } = useTranslation();
    const { success, error: showError, info } = useToast();

    const flashProducts = (flashSale?.products ?? []).map(toCard);

    const navigate = (partial: Partial<PromotionsIndexProps['filters']>, page?: number) => {
        const next = { ...filters, ...partial };
        const params: Record<string, string | number> = {};

        if (next.type) {
            params.type = next.type;
        }

        if (next.sort && next.sort !== 'ending') {
            params.sort = next.sort;
        }

        if (page && page > 1) {
            params.page = page;
        }

        router.get('/promotion', params, { preserveScroll: true, preserveState: true });
    };

    const handleAddToCart = (product: ProductCardModel) => {
        info(t('Choose a product variant'), product.name);
        router.visit(`/product/${product.id}`);
    };

    const handleWishlist = (product: ProductCardModel) => {
        if (!auth?.user) {
            router.visit('/login');

            return;
        }

        router.post(
            `/user/wishlist/items/${product.id}`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => success(t('Saved to your wishlist'), product.name),
                onError: () => showError(t('Could not save this item'), t('Sign in to use your wishlist.')),
            },
        );
    };

    const typeTabs = [
        { value: '', label: t('All promotions'), count: typeCounts.all },
        ...typeOrder
            .filter((type) => typeCounts[type] > 0)
            .map((type) => ({
                value: type,
                label: promotionTypeLabel(type, t),
                count: typeCounts[type],
            })),
    ];

    return (
        <StorefrontLayout compactFooter>
            <Head title={t('Promotions')} />

            <PageContainer className={styles.header}>
                <PageHeader
                    breadcrumbs={[{ label: t('Market'), href: '/' }, { label: t('Promotions') }]}
                    title={t('Promotions')}
                    description={t('Current offers on ShopNest.')}
                    count={formatNumber(promotions.total)}
                />
            </PageContainer>

            {flashSale && (
                <FlashSaleModule
                    endsAt={flashSale.event.end_time}
                    name={flashSale.event.name}
                    products={flashProducts}
                    onAddToCart={handleAddToCart}
                    onToggleWishlist={handleWishlist}
                />
            )}

            <PageContainer className={styles.page}>
                <section id="promotion-list" aria-label={t('Promotions')}>
                    <div className={styles.toolbar}>
                        <div className={styles.tabsWrap}>
                            <Tabs
                                items={typeTabs}
                                value={filters.type ?? ''}
                                onValueChange={(value) => navigate({ type: value === '' ? null : (value as PromotionType) })}
                                variant="filter"
                                ariaLabel={t('Filter promotions')}
                            />
                        </div>

                        <Select
                            value={filters.sort}
                            onChange={(event) => navigate({ sort: event.target.value as 'ending' | 'newest' })}
                            options={[
                                { value: 'ending', label: t('Ending soon') },
                                { value: 'newest', label: t('Newest') },
                            ]}
                            className={styles.sortField}
                            aria-label={t('Sort promotions')}
                        />
                    </div>

                    {promotions.data.length === 0 ? (
                        <EmptyState
                            icon={Tag}
                            title={t('No promotions running')}
                            description={t('Check back soon for new offers.')}
                            actions={
                                filters.type || filters.sort !== 'ending' ? (
                                    <Button asChild variant="secondary" size="sm">
                                        <Link href="/promotion">{t('Clear all filters')}</Link>
                                    </Button>
                                ) : undefined
                            }
                        />
                    ) : (
                        <PromotionBoard promotions={promotions.data} />
                    )}

                    <Pagination
                        className={styles.pagination}
                        page={promotions.current_page}
                        pageCount={promotions.last_page}
                        total={promotions.total}
                        pageSize={promotions.per_page}
                        onPageChange={(page) => navigate({}, page)}
                    />
                </section>
            </PageContainer>
        </StorefrontLayout>
    );
}
