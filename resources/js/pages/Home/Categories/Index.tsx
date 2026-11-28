import { Head, Link, usePage } from '@inertiajs/react';
import { Store } from 'lucide-react';

import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { StorefrontLayout } from '@/components/layout/StorefrontLayout';
import { EmptyState } from '@/components/ui/empty-state';
import { formatNumber } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import styles from './Categories.module.css';

type ChildCategory = {
    id: number;
    name: string;
    slug: string;
    product_count: number;
};

type CategoryGroup = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    image_url: string | null;
    product_count: number;
    children: ChildCategory[];
};

interface CategoriesIndexProps extends Record<string, unknown> {
    categories: CategoryGroup[];
}

export default function CategoriesIndex() {
    const { categories } = usePage<CategoriesIndexProps>().props;
    const { t } = useTranslation();

    return (
        <StorefrontLayout compactFooter>
            <Head title={t('All categories')} />

            <PageContainer className={styles.page}>
                <PageHeader
                    breadcrumbs={[{ label: t('Market'), href: '/' }, { label: t('Categories') }]}
                    title={t('All categories')}
                    description={t('Browse every category on ShopNest.')}
                />

                {categories.length === 0 ? (
                    <EmptyState
                        icon={Store}
                        title={t('No categories yet')}
                        description={t('Categories will appear here once the marketplace team publishes them.')}
                    />
                ) : (
                    <div className={styles.directory}>
                        {categories.map((category, index) => (
                            <section key={category.id} className={styles.group} aria-labelledby={`category-group-${category.id}`}>
                                <div className={styles.groupHead}>
                                    <Link href={`/danh-muc/${category.slug}`} className={styles.groupIdentity}>
                                        <span className={styles.groupMedia}>
                                            {category.image_url ? (
                                                <img
                                                    src={category.image_url}
                                                    alt=""
                                                    loading={index === 0 ? 'eager' : 'lazy'}
                                                    fetchPriority={index === 0 ? 'high' : undefined}
                                                    decoding="async"
                                                    className={styles.groupImage}
                                                />
                                            ) : (
                                                <Store aria-hidden="true" className={styles.groupIcon} />
                                            )}
                                        </span>
                                        <span className={styles.groupLabel}>
                                            <h2 id={`category-group-${category.id}`} className={styles.groupTitle}>
                                                {category.name}
                                            </h2>
                                            <span className={styles.groupMeta}>
                                                {t(':count products', { count: formatNumber(category.product_count) })}
                                            </span>
                                        </span>
                                    </Link>

                                    <Link href={`/danh-muc/${category.slug}`} className={styles.groupAction}>
                                        {t('View category')}
                                    </Link>
                                </div>

                                {category.description && <p className={styles.groupDescription}>{category.description}</p>}

                                {category.children.length > 0 && (
                                    <div className={styles.childGrid}>
                                        {category.children.map((child) => (
                                            <Link key={child.id} href={`/danh-muc/${child.slug}`} className={styles.childLink}>
                                                <span className={styles.childName}>{child.name}</span>
                                                <span className={styles.childCount}>
                                                    {t(':count products', { count: formatNumber(child.product_count) })}
                                                </span>
                                            </Link>
                                        ))}
                                    </div>
                                )}
                            </section>
                        ))}
                    </div>
                )}
            </PageContainer>
        </StorefrontLayout>
    );
}
