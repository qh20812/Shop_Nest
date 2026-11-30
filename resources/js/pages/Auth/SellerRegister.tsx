import { Head } from '@inertiajs/react';

import SellerRegisterForm from '@/components/auth/SellerRegisterForm';
import { AuthBrandPanel } from '@/components/layout/AuthBrandPanel';
import { AuthLayout } from '@/components/layout/AuthLayout';
import { useTranslation } from '@/lib/i18n';

export default function SellerRegister() {
    const { t } = useTranslation();

    return (
        <AuthLayout brand={<AuthBrandPanel role="seller" />} width="wide">
            <Head title={t('Seller registration')} />
            <SellerRegisterForm />
        </AuthLayout>
    );
}
