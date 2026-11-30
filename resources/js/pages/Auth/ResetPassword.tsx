import { Head, useForm } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import * as React from 'react';

import authPage from '@/components/auth/auth-page.module.css';
import { AuthLayout } from '@/components/layout/AuthLayout';
import { Button } from '@/components/ui/button';
import { FormField } from '@/components/ui/form-field';
import { IconButton } from '@/components/ui/icon-button';
import Input from '@/components/ui/input';
import { PasswordStrength } from '@/components/ui/password-strength';
import { TextLink } from '@/components/ui/text-link';
import { Heading, Text } from '@/components/ui/typography';
import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';

interface ResetPasswordProps {
    email: string;
    token: string;
}

export default function ResetPassword({ email, token }: ResetPasswordProps) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors, reset } = useForm({
        token,
        email,
        password: '',
        password_confirmation: '',
    });
    const [showPassword, setShowPassword] = React.useState(false);
    const [showConfirmation, setShowConfirmation] = React.useState(false);

    const onSubmit = (event: React.FormEvent) => {
        event.preventDefault();
        post('/reset-password', {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <AuthLayout variant="centered">
            <Head title={t('Reset password')} />

            <div className={authPage.page}>
                <div className={authPage.intro}>
                    <Heading level={1} size="headline-1">
                        {t('Reset password')}
                    </Heading>
                    <Text size="body-md" tone="muted">
                        {t('Create a new password for :email.', { email: data.email })}
                    </Text>
                </div>

                <form onSubmit={onSubmit} className={authPage.form}>
                    <input type="hidden" name="token" value={data.token} />
                    <input type="hidden" name="email" value={data.email} />

                    <FormField label={t('Email')} error={errors.email ?? errors.token}>
                        <Input id="email" type="email" value={data.email} readOnly />
                    </FormField>

                    <div className={authPage.actions}>
                        <FormField label={t('New password')} required error={errors.password}>
                            <Input
                                id="password"
                                type={showPassword ? 'text' : 'password'}
                                value={data.password}
                                onChange={(event) => setData('password', event.target.value)}
                                placeholder={t('Enter a new password')}
                                autoComplete="new-password"
                                autoFocus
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
                        <PasswordStrength value={data.password} />
                    </div>

                    <FormField label={t('Confirm new password')} required error={errors.password_confirmation}>
                        <Input
                            id="password_confirmation"
                            type={showConfirmation ? 'text' : 'password'}
                            value={data.password_confirmation}
                            onChange={(event) => setData('password_confirmation', event.target.value)}
                            placeholder={t('Re-enter the new password')}
                            autoComplete="new-password"
                            invalid={Boolean(errors.password_confirmation)}
                            trailing={
                                <IconButton
                                    variant="ghost"
                                    size="sm"
                                    label={showConfirmation ? t('Hide password') : t('Show password')}
                                    onClick={() => setShowConfirmation((value) => !value)}
                                >
                                    {showConfirmation ? <EyeOff aria-hidden="true" /> : <Eye aria-hidden="true" />}
                                </IconButton>
                            }
                        />
                    </FormField>

                    <Button type="submit" size="lg" loading={processing} className={authPage.submit}>
                        {t('Reset password')}
                    </Button>
                </form>

                <p className={cx(authPage.footnote, authPage.footnoteCenter)}>
                    <TextLink href="/login" tone="muted" underline={false}>
                        {t('Back to sign in')}
                    </TextLink>
                </p>
            </div>
        </AuthLayout>
    );
}
