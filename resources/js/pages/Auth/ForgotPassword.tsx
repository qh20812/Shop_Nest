import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import * as React from 'react';

import authPage from '@/components/auth/auth-page.module.css';
import { AuthLayout } from '@/components/layout/AuthLayout';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { FormField } from '@/components/ui/form-field';
import Input from '@/components/ui/input';
import { Heading, Text } from '@/components/ui/typography';
import { useTranslation } from '@/lib/i18n';

interface ForgotPasswordProps {
    status?: string;
}

export default function ForgotPassword({ status }: ForgotPasswordProps) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors, reset } = useForm({ email: '' });

    const onSubmit = (event: React.FormEvent) => {
        event.preventDefault();
        post('/forgot-password', {
            onFinish: () => reset('email'),
        });
    };

    return (
        <AuthLayout variant="centered">
            <Head title={t('Forgot password')} />

            <div className={authPage.page}>
                <div className={authPage.intro}>
                    <Heading level={1} size="headline-1">
                        {t('Forgot password?')}
                    </Heading>
                    <Text size="body-md" tone="muted">
                        {t('Enter your email to receive a password reset link.')}
                    </Text>
                </div>

                {status && <Alert tone="success" description={status} />}

                <form onSubmit={onSubmit} className={authPage.form}>
                    <FormField label={t('Email')} required error={errors.email}>
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            value={data.email}
                            onChange={(event) => setData('email', event.target.value)}
                            placeholder={t('you@example.com')}
                            autoComplete="email"
                            autoFocus
                            invalid={Boolean(errors.email)}
                        />
                    </FormField>

                    <Button type="submit" size="lg" loading={processing} className={authPage.submit}>
                        {t('Send reset link')}
                    </Button>
                </form>

                <Link href="/login" className={authPage.back}>
                    <ArrowLeft aria-hidden="true" />
                    {t('Back to sign in')}
                </Link>
            </div>
        </AuthLayout>
    );
}
