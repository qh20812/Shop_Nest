import ProductInfoCell from '@/components/admin/products/ProductInfoCell';
import { ConfirmDialog } from '@/components/feedback/ConfirmDialog';
import { PageHeader } from '@/components/layout/PageHeader';
import WorkspaceLayout from '@/components/layout/WorkspaceLayout';
import { Button } from '@/components/ui/button';
import Combobox from '@/components/ui/combobox';
import { DropdownMenu } from '@/components/ui/dropdown-menu';
import { IconButton } from '@/components/ui/icon-button';
import { Input } from '@/components/ui/input';
import Pagination from '@/components/ui/pagination';
import { Select } from '@/components/ui/select';
import StatusBadge from '@/components/ui/status-badge';
import Table, { type ColumnDef } from '@/components/ui/table';
import { formatVnd } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, MoreHorizontal, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState, type FormEvent } from 'react';

import styles from '../seller.module.css';
import page from './Products.module.css';

interface Category {
    category_id: number;
    name: string | Record<string, string>;
}

interface Brand {
    brand_id: number;
    name: string | Record<string, string>;
}

interface ProductVariant {
    price: number;
    stock_quantity?: number;
}

interface Product {
    product_id: number;
    name: string | Record<string, string>;
    category?: { category_id: number; name: string | Record<string, string> } | null;
    brand?: { brand_id: number; name: string | Record<string, string> } | null;
    status: string;
    variants?: ProductVariant[];
    variants_count?: number;
    variants_sum_stock_quantity?: number | string | null;
    images?: Array<{ image_url: string; is_primary: boolean }>;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedProducts {
    data: Product[];
    links: PaginationLink[];
    /** Laravel paginators expose the filtered total at the root, not under meta. */
    total?: number;
    from?: number;
    to?: number;
    meta?: {
        total?: number;
    };
}

type ProductInfoCellProduct = Parameters<typeof ProductInfoCell>[0]['product'];

interface SellerProductsPageProps extends Record<string, unknown> {
    products: PaginatedProducts;
    filters: {
        search?: string | null;
        category_id?: string | number | null;
        brand_id?: string | number | null;
        status?: string | number | null;
    };
    categories: Category[];
    brands: Brand[];
}

const stockOf = (product: Product) => Number(product.variants_sum_stock_quantity ?? 0);

export default function Index() {
    const { t } = useTranslation();
    const { products, filters, categories, brands } = usePage<SellerProductsPageProps>().props;

    const [search, setSearch] = useState(filters?.search ? String(filters.search) : '');
    const [categoryId, setCategoryId] = useState(filters?.category_id ? String(filters.category_id) : '');
    const [brandId, setBrandId] = useState(filters?.brand_id ? String(filters.brand_id) : '');
    const [status, setStatus] = useState(filters?.status ? String(filters.status) : '');
    const [pendingDelete, setPendingDelete] = useState<Product | null>(null);

    useEffect(() => {
        setSearch(filters?.search ? String(filters.search) : '');
        setCategoryId(filters?.category_id ? String(filters.category_id) : '');
        setBrandId(filters?.brand_id ? String(filters.brand_id) : '');
        setStatus(filters?.status ? String(filters.status) : '');
    }, [filters]);

    const applyFilters = useCallback(() => {
        router.get(
            '/seller/products',
            {
                search: search || undefined,
                category_id: categoryId || undefined,
                brand_id: brandId || undefined,
                status: status || undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }, [brandId, categoryId, search, status]);

    const handleSubmit = useCallback(
        (event: FormEvent<HTMLFormElement>) => {
            event.preventDefault();
            applyFilters();
        },
        [applyFilters],
    );

    const getStringValue = useCallback((value: string | Record<string, string> | undefined | null): string => {
        if (!value) return '';
        if (typeof value === 'string') return value;
        const locale = document.documentElement.lang || 'en';
        return value[locale] || value['en'] || value['vi'] || Object.values(value)[0] || '';
    }, []);

    const getProductStatus = useCallback((productStatus: string) => {
        switch (productStatus) {
            case 'draft':
            case 'pending_approval':
                return 'pending';
            case 'published':
                return 'active';
            case 'hidden':
                return 'inactive';
            default:
                return 'pending';
        }
    }, []);

    const getProductPrice = useCallback((product: Product) => {
        if (!product.variants || product.variants.length === 0) {
            return null;
        }

        const prices = product.variants.map((variant) => Number(variant.price)).filter((price) => !Number.isNaN(price));

        if (prices.length === 0) {
            return null;
        }

        const minPrice = Math.min(...prices);
        const maxPrice = Math.max(...prices);

        if (minPrice === maxPrice) {
            return formatVnd(minPrice);
        }

        return `${formatVnd(minPrice)} - ${formatVnd(maxPrice)}`;
    }, []);

    const handleDelete = useCallback(() => {
        if (!pendingDelete) {
            return;
        }

        router.delete(`/seller/products/${pendingDelete.product_id}`, {
            preserveScroll: true,
        });
    }, [pendingDelete]);

    const productData = useMemo(() => products?.data ?? [], [products]);

    const totalProducts = products?.total ?? products?.meta?.total ?? productData.length;

    const hasFilters = Boolean(search || categoryId || brandId || status);

    const adaptProductForCell = useCallback(
        (product: Product): ProductInfoCellProduct => ({
            ...product,
            category: product.category ?? { name: t('No Category') },
            images: product.images ?? [],
        }),
        [t],
    );

    const productColumns = useMemo<ColumnDef<Product>[]>(
        () => [
            {
                key: 'product',
                header: t('Product'),
                cell: (product) => (
                    <div className={page.productCell}>
                        <ProductInfoCell
                            product={adaptProductForCell(product)}
                            secondary={getStringValue(product.brand?.name) || t('No Brand')}
                            href={`/seller/products/${product.product_id}`}
                        />
                        <div className={page.mobileMeta}>
                            <span className={page.mobilePrice}>{getProductPrice(product) ?? t('No variants')}</span>
                            <StockValue product={product} />
                            <StatusBadge status={getProductStatus(product.status)} />
                        </div>
                    </div>
                ),
            },
            {
                key: 'category',
                header: t('Category'),
                className: page.hideBelow1440,
                cell: (product) => <span className={styles.cellMeta}>{getStringValue(product.category?.name) || t('No Category')}</span>,
            },
            {
                key: 'price_range',
                header: t('Price'),
                align: 'right',
                className: page.hideBelow1280,
                cell: (product) => {
                    const price = getProductPrice(product);

                    return price ? <span className={styles.price}>{price}</span> : <span className={styles.cellMeta}>{t('No variants')}</span>;
                },
            },
            {
                key: 'stock_quantity',
                header: t('Stock'),
                align: 'right',
                className: page.hideBelow1280,
                cell: (product) => <StockValue product={product} />,
            },
            {
                key: 'status',
                header: t('Status'),
                className: page.hideBelow1280,
                cell: (product) => <StatusBadge status={getProductStatus(product.status)} />,
            },
            {
                key: 'actions',
                header: t('Actions'),
                align: 'right',
                cell: (product) => (
                    <DropdownMenu
                        trigger={
                            <IconButton label={t('Open actions')} size="sm">
                                <MoreHorizontal aria-hidden="true" />
                            </IconButton>
                        }
                        items={[
                            {
                                label: t('View'),
                                icon: Eye,
                                href: `/seller/products/${product.product_id}`,
                            },
                            {
                                label: t('Edit'),
                                icon: Pencil,
                                href: `/seller/products/${product.product_id}/edit`,
                            },
                            {
                                label: t('Delete'),
                                icon: Trash2,
                                destructive: true,
                                separatorBefore: true,
                                onSelect: () => setPendingDelete(product),
                            },
                        ]}
                    />
                ),
            },
        ],
        [adaptProductForCell, getProductPrice, getProductStatus, getStringValue, t],
    );

    return (
        <WorkspaceLayout>
            <Head title={t('Seller Product Management')} />

            <div className={page.page}>
                <PageHeader
                    breadcrumbs={[
                        { label: t('Dashboard'), href: '/seller/dashboard' },
                        { label: t('Products'), href: '/seller/products', current: true },
                    ]}
                    title={t('Product Management')}
                    count={`${totalProducts.toLocaleString('vi-VN')} ${t('products')}`}
                    actions={
                        <Button asChild variant="primary" size="md">
                            <Link href="/seller/products/create">
                                <Plus aria-hidden="true" />
                                <span>{t('Create Product')}</span>
                            </Link>
                        </Button>
                    }
                />

                <form onSubmit={handleSubmit}>
                    <div className={`sn-filter-panel__grid sn-glass-surface ${page.toolbar}`}>
                        <div className="sn-filter-panel__search">
                            <Input
                                type="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder={t('Name or SKU')}
                                aria-label={t('Search by product name or SKU...')}
                                leadingIcon={Search}
                                surface="glass"
                            />
                            <Button type="submit" variant="secondary" size="md" surface="glass">
                                {t('Search')}
                            </Button>
                        </div>

                        <div className="sn-filter-panel__field">
                            <Combobox
                                value={categoryId}
                                onChange={setCategoryId}
                                aria-label={t('Category')}
                                surface="glass"
                                options={[
                                    { value: '', label: t('All Categories') },
                                    ...(categories ?? []).map((category) => ({
                                        value: String(category.category_id),
                                        label: getStringValue(category.name),
                                    })),
                                ]}
                                placeholder={t('All Categories')}
                                searchPlaceholder={t('Search category')}
                                emptyMessage={t('No results')}
                            />
                        </div>

                        <div className="sn-filter-panel__field">
                            <Combobox
                                value={brandId}
                                onChange={setBrandId}
                                aria-label={t('Brand')}
                                surface="glass"
                                options={[
                                    { value: '', label: t('All Brands') },
                                    ...(brands ?? []).map((brand) => ({
                                        value: String(brand.brand_id),
                                        label: getStringValue(brand.name),
                                    })),
                                ]}
                                placeholder={t('All Brands')}
                                searchPlaceholder={t('Search brand')}
                                emptyMessage={t('No results')}
                            />
                        </div>

                        <div className="sn-filter-panel__field">
                            <Select value={status} onChange={(event) => setStatus(event.target.value)} aria-label={t('Status')} surface="glass">
                                <option value="">{t('All Statuses')}</option>
                                <option value="draft">{t('Draft')}</option>
                                <option value="pending_approval">{t('Pending Approval')}</option>
                                <option value="published">{t('Published')}</option>
                                <option value="hidden">{t('Hidden')}</option>
                            </Select>
                        </div>

                        {hasFilters && (
                            <Button asChild variant="ghost" size="md" className={page.clear}>
                                <Link href="/seller/products">{t('Clear filters')}</Link>
                            </Button>
                        )}
                    </div>
                </form>

                <div className={page.table}>
                    <Table columns={productColumns} data={productData} rowKey={(product) => product.product_id} empty={t('No products found')} />
                </div>

                <Pagination links={products?.links ?? []} />

                <ConfirmDialog
                    open={pendingDelete !== null}
                    onOpenChange={(open) => {
                        if (!open) setPendingDelete(null);
                    }}
                    title={t('Delete product')}
                    description={`${t('Are you sure you want to delete this product?')} ${pendingDelete ? getStringValue(pendingDelete.name) : ''}`}
                    confirmLabel={t('Delete')}
                    cancelLabel={t('Cancel')}
                    onConfirm={handleDelete}
                />
            </div>
        </WorkspaceLayout>
    );
}

function StockValue({ product }: { product: Product }) {
    const { t } = useTranslation();
    const stock = stockOf(product);

    if (stock <= 0) {
        return <span className={page.stockEmpty}>{t('Out of stock')}</span>;
    }

    return (
        <span className={page.stock}>
            {stock.toLocaleString('vi-VN')} {t('units')}
        </span>
    );
}
