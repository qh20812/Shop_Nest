import { Head, router, usePage } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import * as React from 'react';

import authPage from '@/components/auth/auth-page.module.css';
import { AuthBrandPanel } from '@/components/layout/AuthBrandPanel';
import { AuthLayout } from '@/components/layout/AuthLayout';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { FormField } from '@/components/ui/form-field';
import { IconButton } from '@/components/ui/icon-button';
import Input from '@/components/ui/input';
import { TextLink } from '@/components/ui/text-link';
import { Heading, Text } from '@/components/ui/typography';
import { useTranslation } from '@/lib/i18n';

interface LoginPageProps extends Record<string, unknown> {
    status?: string | null;
    canResetPassword?: boolean;
    errors?: {
        google?: string;
    };
}

export default function LoginPage() {
    const { status, canResetPassword, errors: pageErrors } = usePage<LoginPageProps>().props;
    const { t } = useTranslation();
    const googleError = pageErrors?.google;
    const [formData, setFormData] = React.useState({
        identifier: '',
        password: '',
        remember: false,
    });
    const [errors, setErrors] = React.useState({ identifier: '', password: '' });
    const [showPassword, setShowPassword] = React.useState(false);
    const [submitting, setSubmitting] = React.useState(false);

    const validateForm = (data = formData) => {
        const nextErrors = {
            identifier: data.identifier.trim() ? '' : t('Email, phone number or username is required.'),
            password: data.password ? '' : t('Password is required.'),
        };

        setErrors(nextErrors);

        return Object.values(nextErrors).every((error) => error === '');
    };

    const handleSubmit = (event: React.FormEvent) => {
        event.preventDefault();
        setErrors({ identifier: '', password: '' });

        if (!validateForm()) {
            return;
        }

        setSubmitting(true);
        router.post(
            '/login',
            {
                identifier: formData.identifier.trim(),
                password: formData.password,
                remember: formData.remember,
            },
            {
                onError: (serverErrors) => {
                    setErrors({
                        identifier: (serverErrors as Record<string, string>).identifier ?? '',
                        password: (serverErrors as Record<string, string>).password ?? '',
                    });
                },
                onFinish: () => setSubmitting(false),
            },
        );
    };

    return (
        <AuthLayout brand={<AuthBrandPanel role="customer" />}>
            <Head title={t('Login')} />

            <div className={authPage.page}>
                <div className={authPage.intro}>
                    <Heading level={1} size="headline-1">
                        {t('Login')}
                    </Heading>
                    <Text size="body-md" tone="muted">
                        {t('Continue with your account to track orders and your cart.')}
                    </Text>
                </div>

                {status && <Alert tone="success" description={status} />}
                {googleError && <Alert tone="danger" title={t('Google sign-in failed')} description={googleError} />}

                <form onSubmit={handleSubmit} className={authPage.form} noValidate>
                    <FormField label={t('Email, phone number or username')} required error={errors.identifier}>
                        <Input
                            name="identifier"
                            value={formData.identifier}
                            onChange={(event) => setFormData((current) => ({ ...current, identifier: event.target.value }))}
                            placeholder={t('you@example.com or 0912 345 678')}
                            autoComplete="username"
                            invalid={Boolean(errors.identifier)}
                        />
                    </FormField>

                    <FormField label={t('Password')} required error={errors.password}>
                        <Input
                            name="password"
                            type={showPassword ? 'text' : 'password'}
                            value={formData.password}
                            onChange={(event) => setFormData((current) => ({ ...current, password: event.target.value }))}
                            placeholder={t('Enter password')}
                            autoComplete="current-password"
                            invalid={Boolean(errors.password)}
                            trailing={
                                <IconButton
                                    variant="ghost"
                                    size="sm"
                                    label={showPassword ? t('Hide password') : t('Show password')}
                                    onClick={() => setShowPassword((value) => !value)}
                                >
                                    {showPassword ? <EyeOff aria-hidden="true" /> : <Eye aria-hidden="true" />}
                                </IconButton>
                            }
                        />
                    </FormField>

                    <div className={authPage.row}>
                        <Checkbox
                            checked={formData.remember}
                            onCheckedChange={(checked) => setFormData((current) => ({ ...current, remember: checked === true }))}
                            label={t('Remember me')}
                        />
                        {canResetPassword !== false && (
                            <TextLink href="/forgot-password" tone="muted" underline={false}>
                                {t('Forgot password?')}
                            </TextLink>
                        )}
                    </div>

                    <Button type="submit" size="lg" loading={submitting} className={authPage.submit}>
                        {t('Sign in')}
                    </Button>

                    <div className={authPage.divider} aria-hidden="true">
                        <span>{t('or')}</span>
                    </div>

                    <Button
                        type="button"
                        variant="secondary"
                        size="lg"
                        className={authPage.google}
                        onClick={() => {
                            window.location.href = '/auth/google';
                        }}
                    >
                        <img src="/google-color-svgrepo-com.svg" alt="" className={authPage.googleLogo} />
                        {t('Continue with Google')}
                    </Button>
                </form>

                <p className={authPage.footnote}>
                    {t("Don't have an account?")}{' '}
                    <TextLink href="/register" tone="accent" underline={false}>
                        {t('Create a new account')}
                    </TextLink>
                </p>

                <div className={authPage.aside}>
                    <p className={authPage.asideText}>{t('Are you a business partner?')}</p>
                    <div className={authPage.asideLinks}>
                        <TextLink href="/register/seller" tone="ink" underline={false}>
                            {t('Sell on ShopNest')}
                        </TextLink>
                    </div>
                </div>
            </div>
        </AuthLayout>
    );
}
