import { Head, Link, usePage } from '@inertiajs/react';

import { ProductBrowser, type ActiveFiltersData, type FilterOptions, type ProductList } from '@/components/commerce/ProductBrowser';
import { PageContainer } from '@/components/layout/PageContainer';
import { StorefrontLayout } from '@/components/layout/StorefrontLayout';
import { Breadcrumbs } from '@/components/ui/breadcrumbs';
import Select from '@/components/ui/select';
import { Heading, Text } from '@/components/ui/typography';
import { useProductFilters } from '@/hooks/useProductFilters';
import { formatNumber } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import styles from './Categories.module.css';

type CategorySummary = {
    id: number;
    name: string;
    slug: string;
};

interface CategoryPageProps extends Record<string, unknown> {
    category: CategorySummary & {
        description: string | null;
        image_url: string | null;
    };
    ancestors: CategorySummary[];
    children: (CategorySummary & { product_count: number })[];
    products: ProductList;
    filters: FilterOptions;
    activeFilters: ActiveFiltersData;
    auth?: { user: { id: number } | null } | null;
}

export default function CategoryShow() {
    const { category, ancestors, children, products, filters, activeFilters, auth } = usePage<CategoryPageProps>().props;
    const { t } = useTranslation();
    const { updateFilters } = useProductFilters(`/danh-muc/${category.slug}`, activeFilters);

    const breadcrumbs = [
        { label: t('Market'), href: '/' },
        { label: t('Categories'), href: '/danh-muc' },
        ...ancestors.map((ancestor) => ({ label: ancestor.name, href: `/danh-muc/${ancestor.slug}` })),
        { label: category.name },
    ];

    return (
        <StorefrontLayout compactFooter>
            <Head title={category.name}>{category.description && <meta name="description" content={category.description} />}</Head>

            <PageContainer className={styles.page}>
                <header className={styles.hero}>
                    <Breadcrumbs items={breadcrumbs} as="div" />

                    <div className={styles.heroGrid} data-has-media={category.image_url ? 'true' : undefined}>
                        <div className={styles.heroCopy}>
                            <Heading level={1} size="headline-1">
                                {category.name}
                            </Heading>

                            {category.description && (
                                <Text size="body-md" tone="muted" className={styles.heroDescription}>
                                    {category.description}
                                </Text>
                            )}

                            <p className={styles.heroMeta}>{t(':count products', { count: formatNumber(products.total) })}</p>

                            {children.length > 0 && (
                                <nav aria-label={t('Subcategories')} className={styles.childNav}>
                                    {children.map((child) => (
                                        <Link key={child.id} href={`/danh-muc/${child.slug}`} className={styles.childChip}>
                                            {child.name}
                                            <span className={styles.childChipCount}>{formatNumber(child.product_count)}</span>
                                        </Link>
                                    ))}
                                </nav>
                            )}
                        </div>

                        {category.image_url && (
                            <div className={styles.heroMedia}>
                                <img src={category.image_url} alt={category.name} loading="eager" decoding="async" className={styles.heroImage} />
                            </div>
                        )}
                    </div>
                </header>

                <ProductBrowser
                    endpoint={`/danh-muc/${category.slug}`}
                    products={products}
                    filters={filters}
                    activeFilters={activeFilters}
                    auth={auth}
                    showCategoryFilter={false}
                    resultsLabel={t('Products in :name', { name: category.name })}
                    emptyTitle={t('No products in this category yet')}
                    emptyDescription={t('Try another filter or browse all categories.')}
                    toolbar={
                        <div className={styles.sortRow}>
                            <Select
                                value={activeFilters.sort ?? 'popular'}
                                onChange={(event) => updateFilters({ sort: event.target.value })}
                                options={filters.sortOptions}
                                className={styles.sortField}
                                aria-label={t('Sort products')}
                            />
                        </div>
                    }
                />
            </PageContainer>
        </StorefrontLayout>
    );
}
