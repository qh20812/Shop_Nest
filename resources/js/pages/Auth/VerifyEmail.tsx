import { Head, useForm } from '@inertiajs/react';
import { LogOut, MailCheck } from 'lucide-react';

import authPage from '@/components/auth/auth-page.module.css';
import { ResultState } from '@/components/feedback/ResultState';
import { AuthLayout } from '@/components/layout/AuthLayout';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/i18n';

interface VerifyEmailProps {
    status?: string;
}

export default function VerifyEmail({ status }: VerifyEmailProps) {
    const { t } = useTranslation();
    const { post, processing } = useForm();

    const resend = () => post('/email/verification-notification');
    const logout = () => post('/logout');

    return (
        <AuthLayout variant="centered">
            <Head title={t('Verify email')} />

            <div className={authPage.page}>
                {status === 'verification-link-sent' && (
                    <Alert
                        tone="success"
                        title={t('A new link was sent')}
                        description={t('A new verification link was sent to the email you registered with.')}
                    />
                )}

                <ResultState
                    status="pending"
                    headingLevel={1}
                    title={t('Verify your email')}
                    message={t('Open the verification link in your email to finish signing up. If it has not arrived, you can resend it.')}
                    actions={
                        <>
                            <Button loading={processing} leftIcon={MailCheck} onClick={resend}>
                                {t('Resend verification email')}
                            </Button>
                            <Button variant="ghost" leftIcon={LogOut} onClick={logout}>
                                {t('Sign out')}
                            </Button>
                        </>
                    }
                />
            </div>
        </AuthLayout>
    );
}
