import { Link, usePage } from '@inertiajs/react';
import { CheckCircle2, Headset, Mail } from 'lucide-react';

import { Eyebrow, Text } from '@/components/ui/typography';
import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';

import { BrandMark } from './BrandMark';

type AuthRole = 'customer' | 'seller' | 'shipper';

type AuthBrandPanelProps = {
    role?: AuthRole;
    eyebrow?: string;
    headline?: string;
    description?: string;
    className?: string;
};

const roleContentKeys: Record<AuthRole, { eyebrow: string; headline: string; description: string }> = {
    customer: {
        eyebrow: 'Small market, warm home',
        headline: 'Real goods, real people, real stories.',
        description:
            'Everything for a Vietnamese home: electronics, home appliances, furniture, mother and baby, fashion and beauty from verified shops.',
    },
    seller: {
        eyebrow: 'For sellers',
        headline: 'Bring your shop to the right people.',
        description: 'ShopNest selects considerate sellers, keeps sourcing transparent and supports you from opening day to your first order.',
    },
    shipper: {
        eyebrow: 'For delivery partners',
        headline: 'Every parcel, one smooth run.',
        description: 'Join the ShopNest delivery network, receive clear orders and ride with thousands of Vietnamese homes.',
    },
};

const trustPointKeys = ['Verified shops', 'Returns per policy', 'Hotline support'];

export function AuthBrandPanel({ role = 'customer', eyebrow, headline, description, className }: AuthBrandPanelProps) {
    const { t } = useTranslation();
    const siteContact = usePage<{ siteContact?: { email: string; phone: string; phone_display?: string } }>().props.siteContact;
    const contactEmail = siteContact?.email || 'support@shopnest.id.vn';
    const contactPhone = siteContact?.phone_display || siteContact?.phone || '1900 6886';
    const content = roleContentKeys[role];

    return (
        <div className={cx('sn-auth__panel-inner', className)}>
            <div className="sn-auth__panel-copy">
                <Link href="/" className={cx('sn-brand', 'sn-auth__panel-brand')}>
                    <BrandMark />
                    <span className="sn-brand__name">ShopNest</span>
                </Link>

                <Eyebrow tone="accent">{eyebrow ?? t(content.eyebrow)}</Eyebrow>
                <p className="sn-auth__panel-headline">{headline ?? t(content.headline)}</p>
                <Text size="body-md" tone="muted">
                    {description ?? t(content.description)}
                </Text>
            </div>

            <div className="sn-auth__panel-foot">
                <div className="sn-auth__trust">
                    {trustPointKeys.map((point) => (
                        <span key={point} className="sn-auth__trust-item">
                            <CheckCircle2 aria-hidden="true" className="sn-auth__trust-icon" />
                            {t(point)}
                        </span>
                    ))}
                </div>
                <div className="sn-auth__contact">
                    <a href={`tel:${contactPhone.replace(/[^0-9+]/g, '')}`} className="sn-auth__contact-link">
                        <Headset aria-hidden="true" className="sn-auth__contact-icon" />
                        {contactPhone}
                    </a>
                    <a href={`mailto:${contactEmail}`} className="sn-auth__contact-link">
                        <Mail aria-hidden="true" className="sn-auth__contact-icon" />
                        {contactEmail}
                    </a>
                </div>
            </div>
        </div>
    );
}

export type { AuthBrandPanelProps, AuthRole };
export default AuthBrandPanel;
