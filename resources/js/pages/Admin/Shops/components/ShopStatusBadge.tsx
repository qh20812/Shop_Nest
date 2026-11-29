import { Badge, type BadgeTone } from '@/components/ui/badge';
import { useTranslation } from '@/lib/i18n';

const tones: Record<string, BadgeTone> = {
    pending: 'warning',
    active: 'success',
    suspended: 'accent',
    rejected: 'danger',
};

const labels: Record<string, string> = {
    pending: 'Pending',
    active: 'Active',
    suspended: 'Suspended',
    rejected: 'Rejected',
};

interface ShopStatusBadgeProps {
    status?: string | null;
}

export default function ShopStatusBadge({ status }: ShopStatusBadgeProps) {
    const { t } = useTranslation();
    const value = status || 'pending';

    return <Badge tone={tones[value] ?? 'neutral'}>{labels[value] ? t(labels[value]) : value}</Badge>;
}
