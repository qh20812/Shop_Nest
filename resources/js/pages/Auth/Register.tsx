import { Head, router } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import * as React from 'react';

import authPage from '@/components/auth/auth-page.module.css';
import { AuthBrandPanel } from '@/components/layout/AuthBrandPanel';
import { AuthLayout } from '@/components/layout/AuthLayout';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { FormField } from '@/components/ui/form-field';
import { IconButton } from '@/components/ui/icon-button';
import Input from '@/components/ui/input';
import { PasswordStrength } from '@/components/ui/password-strength';
import { TextLink } from '@/components/ui/text-link';
import { Heading, Text } from '@/components/ui/typography';
import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';

const EMAIL_PATTERN = /\S+@\S+\.\S+/;
const PHONE_PATTERN = /^\+?[0-9]{9,15}$/;
const USERNAME_PATTERN = /^[a-zA-Z0-9_.]+$/;
const PASSWORD_PATTERN = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/;

export default function RegisterPage() {
    const { t } = useTranslation();
    const [formData, setFormData] = React.useState({
        identifier: '',
        password: '',
        confirmPassword: '',
        agreeToTerms: false,
    });
    const [errors, setErrors] = React.useState({
        identifier: '',
        password: '',
        confirmPassword: '',
        agreeToTerms: '',
    });
    const [showPassword, setShowPassword] = React.useState(false);
    const [showConfirmPassword, setShowConfirmPassword] = React.useState(false);
    const [processing, setProcessing] = React.useState(false);

    const validateForm = (data = formData) => {
        const identifier = data.identifier.trim();

        const nextErrors = {
            identifier: '',
            password: '',
            confirmPassword: '',
            agreeToTerms: '',
        };

        if (!identifier) {
            nextErrors.identifier = t('Email, phone number or username is required.');
        } else if (!EMAIL_PATTERN.test(identifier) && !PHONE_PATTERN.test(identifier) && !USERNAME_PATTERN.test(identifier)) {
            nextErrors.identifier = t('Email, phone number or username is invalid.');
        }

        if (!data.password) {
            nextErrors.password = t('Password is required.');
        } else if (data.password.length < 8) {
            nextErrors.password = t('Password must be at least 8 characters.');
        } else if (!PASSWORD_PATTERN.test(data.password)) {
            nextErrors.password = t('Password must contain uppercase, lowercase, a number and a special character.');
        }

        if (!data.confirmPassword) {
            nextErrors.confirmPassword = t('Password confirmation is required.');
        } else if (data.password !== data.confirmPassword) {
            nextErrors.confirmPassword = t('Password confirmation does not match.');
        }

        if (!data.agreeToTerms) {
            nextErrors.agreeToTerms = t('You must agree to the Terms of Service.');
        }

        setErrors(nextErrors);

        return Object.values(nextErrors).every((error) => error === '');
    };

    const handleSubmit = (event: React.FormEvent) => {
        event.preventDefault();
        setErrors({ identifier: '', password: '', confirmPassword: '', agreeToTerms: '' });

        if (!validateForm()) {
            return;
        }

        setProcessing(true);
        router.post(
            route('register.store'),
            {
                identifier: formData.identifier,
                password: formData.password,
                confirmPassword: formData.confirmPassword,
                agreeToTerms: formData.agreeToTerms,
            },
            {
                onError: (serverErrors) => {
                    setErrors({
                        identifier: serverErrors.identifier ?? '',
                        password: serverErrors.password ?? '',
                        confirmPassword: serverErrors.confirmPassword ?? '',
                        agreeToTerms: serverErrors.agreeToTerms ?? '',
                    });
                },
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <AuthLayout brand={<AuthBrandPanel role="customer" />} width="wide">
            <Head title={t('Create a new account')} />

            <div className={authPage.page}>
                <div className={authPage.intro}>
                    <Heading level={1} size="headline-1">
                        {t('Create a new account')}
                    </Heading>
                    <Text size="body-md" tone="muted">
                        {t('Start shopping with ShopNest.')}
                    </Text>
                </div>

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

                    <div className={authPage.actions}>
                        <FormField label={t('Password')} required error={errors.password}>
                            <Input
                                name="password"
                                type={showPassword ? 'text' : 'password'}
                                value={formData.password}
                                onChange={(event) => setFormData((current) => ({ ...current, password: event.target.value }))}
                                placeholder={t('Create your password')}
                                autoComplete="new-password"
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
                        <PasswordStrength value={formData.password} />
                    </div>

                    <FormField label={t('Confirm password')} required error={errors.confirmPassword}>
                        <Input
                            name="confirmPassword"
                            type={showConfirmPassword ? 'text' : 'password'}
                            value={formData.confirmPassword}
                            onChange={(event) => setFormData((current) => ({ ...current, confirmPassword: event.target.value }))}
                            placeholder={t('Re-enter your password')}
                            autoComplete="new-password"
                            invalid={Boolean(errors.confirmPassword)}
                            trailing={
                                <IconButton
                                    variant="ghost"
                                    size="sm"
                                    label={showConfirmPassword ? t('Hide password') : t('Show password')}
                                    onClick={() => setShowConfirmPassword((value) => !value)}
                                >
                                    {showConfirmPassword ? <EyeOff aria-hidden="true" /> : <Eye aria-hidden="true" />}
                                </IconButton>
                            }
                        />
                    </FormField>

                    <div className={authPage.check}>
                        <Checkbox
                            checked={formData.agreeToTerms}
                            onCheckedChange={(checked) => setFormData((current) => ({ ...current, agreeToTerms: checked === true }))}
                            label={t('I agree to the ShopNest terms.')}
                        />
                        <p className={authPage.legal}>
                            {t('Read the')}{' '}
                            <TextLink href="/terms" tone="accent" underline={false}>
                                {t('Terms of Service')}
                            </TextLink>{' '}
                            {t('and')}{' '}
                            <TextLink href="/privacy-policy" tone="accent" underline={false}>
                                {t('Privacy Policy')}
                            </TextLink>
                            .
                        </p>
                        {errors.agreeToTerms && (
                            <span role="alert" className="sn-field__error">
                                {errors.agreeToTerms}
                            </span>
                        )}
                    </div>

                    <Button type="submit" size="lg" loading={processing} className={authPage.submit}>
                        {t('Register')}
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
                        {t('Sign up with Google')}
                    </Button>
                </form>

                <p className={authPage.footnote}>
                    {t('Already have an account?')}{' '}
                    <TextLink href="/login" tone="accent" underline={false}>
                        {t('Sign in now')}
                    </TextLink>
                </p>

                <p className={cx(authPage.legal, authPage.legalCenter)}>
                    {t('Want to sell?')}{' '}
                    <TextLink href="/register/seller" tone="ink" underline={false}>
                        {t('Register as a seller')}
                    </TextLink>
                </p>
            </div>
        </AuthLayout>
    );
}
