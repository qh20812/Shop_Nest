import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, Filter } from 'lucide-react';
import { useMemo, useState } from 'react';

import { PageHeader } from '@/components/layout/PageHeader';
import WorkspaceLayout from '@/components/layout/WorkspaceLayout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import DataTable from '@/components/ui/data-table';
import FormField from '@/components/ui/form-field';
import Pagination from '@/components/ui/pagination';
import { Select } from '@/components/ui/select';
import { cx } from '@/lib/cx';
import { formatDateTime, formatNumber } from '@/lib/format';
import { useTranslation } from '@/lib/i18n';

import styles from './Shops.module.css';

interface ShopSummary {
    id: number;
    username?: string;
    first_name?: string;
    last_name?: string;
    shop_status?: string;
}

interface Violation {
    id: number;
    violation_type?: string;
    severity?: string;
    description?: string;
    status?: string;
    created_at?: string;
    reported_by?: { username?: string; first_name?: string; last_name?: string } | null;
}

interface PageProps extends Record<string, unknown> {
    shop: ShopSummary;
    violations: {
        data: Violation[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
        total?: number;
        from?: number | null;
        to?: number | null;
    };
    filters: { status?: string; severity?: string };
}

const severityTone = (severity?: string) => {
    if (severity === 'critical' || severity === 'high') {
        return 'danger' as const;
    }

    if (severity === 'medium') {
        return 'warning' as const;
    }

    return 'neutral' as const;
};

export default function Violations() {
    const { t } = useTranslation();
    const { shop, violations, filters = {} } = usePage<PageProps>().props;

    const [status, setStatus] = useState(filters.status ?? '');
    const [severity, setSeverity] = useState(filters.severity ?? '');

    const shopName = shop.username || `${shop.first_name ?? ''} ${shop.last_name ?? ''}`.trim() || `#${shop.id}`;

    const applyFilters = () => {
        router.get(`/admin/shops/${shop.id}/violations`, { status: status || undefined, severity: severity || undefined }, { preserveState: true });
    };

    const resetFilters = () => {
        setStatus('');
        setSeverity('');
        router.get(`/admin/shops/${shop.id}/violations`, {}, { preserveState: true });
    };

    const columns = useMemo(
        () => [
            {
                key: 'type',
                header: t('Violation Type'),
                cell: (violation: Violation) => <span className={styles.shopName}>{violation.violation_type || '-'}</span>,
            },
            {
                key: 'severity',
                header: t('Severity'),
                cell: (violation: Violation) => <Badge tone={severityTone(violation.severity)}>{t(ucfirst(violation.severity ?? 'low'))}</Badge>,
            },
            {
                key: 'description',
                header: t('Description'),
                cell: (violation: Violation) => <span className={styles.muted}>{violation.description}</span>,
            },
            {
                key: 'status',
                header: t('Status'),
                cell: (violation: Violation) => (
                    <Badge tone={violation.status === 'resolved' ? 'success' : 'warning'}>{t(ucfirst(violation.status ?? 'open'))}</Badge>
                ),
            },
            {
                key: 'reporter',
                header: t('Reported By'),
                cell: (violation: Violation) => {
                    const reporter = violation.reported_by;
                    const name = reporter ? `${reporter.first_name ?? ''} ${reporter.last_name ?? ''}`.trim() || reporter.username : t('System');
                    return <span className={styles.muted}>{name}</span>;
                },
            },
            {
                key: 'created_at',
                header: t('Timestamp'),
                cell: (violation: Violation) => (
                    <span className={styles.numeric}>{violation.created_at ? formatDateTime(violation.created_at) : '-'}</span>
                ),
            },
        ],
        [t],
    );

    const total = violations.total ?? 0;
    const rangeLabel =
        total > 0 ? `${formatNumber(violations.from ?? 0)}-${formatNumber(violations.to ?? 0)} / ${formatNumber(total)}` : formatNumber(0);
    const hasFilters = Boolean(filters.status || filters.severity);

    return (
        <WorkspaceLayout>
            <Head title={`${shopName} - ${t('Violations')}`} />

            <div className={styles.page}>
                <PageHeader
                    breadcrumbs={[
                        { label: t('Dashboard'), href: '/admin/dashboard' },
                        { label: t('Shops'), href: '/admin/shops' },
                        { label: shopName, href: `/admin/shops/${shop.id}` },
                        { label: t('Violations'), current: true },
                    ]}
                    title={t('Violations')}
                    count={formatNumber(total)}
                    description={shopName}
                    actions={
                        <Button asChild variant="secondary" size="sm">
                            <Link href={`/admin/shops/${shop.id}`}>{t('Back to Shop')}</Link>
                        </Button>
                    }
                />

                <form
                    className={cx(styles.filters, 'sn-glass-surface')}
                    aria-label={t('Filters')}
                    onSubmit={(event) => {
                        event.preventDefault();
                        applyFilters();
                    }}
                >
                    <FormField className={styles.filterField} label={t('Status')} htmlFor="violation-status-filter">
                        <Select id="violation-status-filter" value={status} onChange={(event) => setStatus(event.target.value)} surface="glass">
                            <option value="">{t('All')}</option>
                            <option value="open">{t('Open')}</option>
                            <option value="resolved">{t('Resolved')}</option>
                            <option value="dismissed">{t('Dismissed')}</option>
                        </Select>
                    </FormField>

                    <FormField className={styles.filterField} label={t('Severity')} htmlFor="violation-severity-filter">
                        <Select id="violation-severity-filter" value={severity} onChange={(event) => setSeverity(event.target.value)} surface="glass">
                            <option value="">{t('All')}</option>
                            <option value="low">{t('Low')}</option>
                            <option value="medium">{t('Medium')}</option>
                            <option value="high">{t('High')}</option>
                            <option value="critical">{t('Critical')}</option>
                        </Select>
                    </FormField>

                    <div className={styles.filterActions}>
                        <Button type="button" variant="secondary" onClick={resetFilters}>
                            {t('Reset')}
                        </Button>
                        <Button type="submit" variant="primary" leftIcon={Filter}>
                            {t('Apply')}
                        </Button>
                    </div>
                </form>

                <div className={styles.table}>
                    <DataTable
                        columns={columns}
                        data={violations.data}
                        headerTitle={t('Shop Violations')}
                        headerIcon={AlertTriangle}
                        headerMeta={rangeLabel}
                        emptyMessage={hasFilters ? t('No violations match the filters.') : t('No violations recorded')}
                    />
                </div>

                <Pagination links={violations.links} filters={{ status, severity }} />
            </div>
        </WorkspaceLayout>
    );
}

const ucfirst = (value: string) => (value ? value.charAt(0).toUpperCase() + value.slice(1) : value);
