import { Head, usePage } from '@inertiajs/react';
import * as React from 'react';

import { CategoryPills } from '@/components/commerce/CategoryPills';
import { ProductBrowser, type ActiveFiltersData, type FilterOptions, type ProductList } from '@/components/commerce/ProductBrowser';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { StorefrontLayout } from '@/components/layout/StorefrontLayout';
import { SearchInput } from '@/components/ui/search-input';
import Select from '@/components/ui/select';
import { useProductFilters } from '@/hooks/useProductFilters';
import { formatNumber } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import styles from './Search.module.css';

interface SearchPageProps extends Record<string, unknown> {
    query: string;
    total: number;
    products: ProductList;
    filters: FilterOptions;
    activeFilters: ActiveFiltersData;
    auth?: {
        user: { id: number } | null;
    } | null;
}

export default function SearchPage() {
    const { query, products, filters, activeFilters, auth } = usePage<SearchPageProps>().props;
    const { t } = useTranslation();
    const [searchValue, setSearchValue] = React.useState(query ?? '');
    const { updateFilters } = useProductFilters('/search', activeFilters, query);
    const selectedCategoryIds = (activeFilters.category_ids ?? []).map(Number);

    React.useEffect(() => {
        setSearchValue(query ?? '');
    }, [query]);

    return (
        <StorefrontLayout compactFooter>
            <Head title={query ? t('Search: :query', { query }) : t('Search products')} />

            <PageContainer className={styles.page}>
                <PageHeader
                    breadcrumbs={[{ label: t('Market'), href: '/' }, { label: t('Search') }]}
                    eyebrow={query ? t('Search results') : t('All products')}
                    title={query ? t('Results for “:query”', { query }) : t('Find something for your home')}
                    description={t(':count items found.', { count: formatNumber(products.total) })}
                    actions={
                        <div className={styles.headerActions}>
                            <SearchInput
                                value={searchValue}
                                onChange={(event) => setSearchValue(event.target.value)}
                                onSubmit={(value) => updateFilters({ search: value })}
                                placeholder={t('Search for laptops, air fryers, strollers...')}
                                className={styles.searchField}
                            />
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

                <ProductBrowser
                    endpoint="/search"
                    products={products}
                    filters={filters}
                    activeFilters={activeFilters}
                    auth={auth}
                    toolbar={
                        <CategoryPills
                            items={[
                                { value: '', label: t('All') },
                                ...filters.categories.map((category) => ({ value: category.id, label: category.name })),
                            ]}
                            value={selectedCategoryIds.length === 1 ? selectedCategoryIds[0] : ''}
                            onChange={(value) => updateFilters({ category_ids: value === '' ? [] : [Number(value)] })}
                        />
                    }
                />
            </PageContainer>
        </StorefrontLayout>
    );
}
