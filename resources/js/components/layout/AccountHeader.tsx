import * as React from 'react';

import { Badge } from '@/components/ui/badge';
import { Breadcrumbs, type BreadcrumbItem } from '@/components/ui/breadcrumbs';
import { Heading, Text } from '@/components/ui/typography';
import { cx } from '@/lib/cx';

type AccountHeaderProps = {
    breadcrumbs?: BreadcrumbItem[];
    title: React.ReactNode;
    description?: React.ReactNode;
    count?: React.ReactNode;
    actions?: React.ReactNode;
    mobileNav?: React.ReactNode;
    className?: string;
};

/**
 * Record masthead for the account area: breadcrumb, title, description,
 * page actions and the mobile directory control. No eyebrow.
 */
export function AccountHeader({ breadcrumbs, title, description, count, actions, mobileNav, className }: AccountHeaderProps) {
    return (
        <header className={cx('sn-account-header', className)}>
            {breadcrumbs && breadcrumbs.length > 0 && <Breadcrumbs items={breadcrumbs} as="div" />}

            <div className="sn-account-header__main">
                <div className="sn-account-header__heading">
                    <div className="sn-account-header__title-row">
                        <Heading level={1} size="headline-2" className="sn-account-header__title">
                            {title}
                        </Heading>
                        {count !== undefined && count !== null && (
                            <Badge tone="neutral" size="md">
                                {count}
                            </Badge>
                        )}
                    </div>
                    {description && (
                        <Text size="body-md" tone="muted" className="sn-account-header__desc">
                            {description}
                        </Text>
                    )}
                </div>

                {actions && <div className="sn-account-header__actions">{actions}</div>}
            </div>

            {mobileNav && <div className="sn-account-header__mobile-nav">{mobileNav}</div>}
        </header>
    );
}

export type { AccountHeaderProps };
export default AccountHeader;
