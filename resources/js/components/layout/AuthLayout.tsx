import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import * as React from 'react';

import LanguageSwitcher from '@/components/ui/language-switcher';
import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';

import { AuthBrandPanel } from './AuthBrandPanel';
import { BrandMark } from './BrandMark';

type AuthLayoutProps = {
    children: React.ReactNode;
    variant?: 'split' | 'centered';
    width?: 'default' | 'wide';
    brand?: React.ReactNode;
    className?: string;
};

function AuthUtility() {
    const { t } = useTranslation();

    return (
        <div className="sn-auth__utility sn-glass-surface">
            <Link href="/" className="sn-auth__back">
                <ArrowLeft aria-hidden="true" />
                {t('Back to store')}
            </Link>
            <LanguageSwitcher surface="glass" />
        </div>
    );
}

export function AuthLayout({ children, variant = 'split', width = 'default', brand, className }: AuthLayoutProps) {
    const { t } = useTranslation();
    const stackClassName = cx('sn-auth__stack', width === 'wide' && 'sn-auth__stack--wide');

    if (variant === 'centered') {
        return (
            <div className={cx('sn-shell sn-auth', className)} data-variant="centered">
                <a href="#main-content" className="sn-skip-link">
                    {t('Skip to main content')}
                </a>
                <div className="sn-auth__topbar">
                    <Link href="/" className="sn-brand">
                        <BrandMark />
                        <span className="sn-brand__name">ShopNest</span>
                    </Link>
                    <AuthUtility />
                </div>
                <main id="main-content" tabIndex={-1} className="sn-auth__main sn-auth__main--centered">
                    <div className={stackClassName}>
                        <div className="sn-auth__form">{children}</div>
                    </div>
                </main>
            </div>
        );
    }

    return (
        <div className={cx('sn-shell sn-auth', className)} data-variant="split">
            <a href="#main-content" className="sn-skip-link">
                {t('Skip to main content')}
            </a>
            <aside className="sn-auth__panel">{brand ?? <AuthBrandPanel />}</aside>
            <main id="main-content" tabIndex={-1} className="sn-auth__main">
                <div className={stackClassName}>
                    <AuthUtility />
                    <div className="sn-auth__form">
                        <div className="sn-auth__mobile-brand">
                            <BrandMark />
                            <span className="sn-brand__name">ShopNest</span>
                        </div>
                        {children}
                    </div>
                </div>
            </main>
        </div>
    );
}

export default AuthLayout;
