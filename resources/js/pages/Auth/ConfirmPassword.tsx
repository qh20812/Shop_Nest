import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Eye, EyeOff } from 'lucide-react';
import * as React from 'react';

import authPage from '@/components/auth/auth-page.module.css';
import { AuthLayout } from '@/components/layout/AuthLayout';
import { Button } from '@/components/ui/button';
import { FormField } from '@/components/ui/form-field';
import { IconButton } from '@/components/ui/icon-button';
import Input from '@/components/ui/input';
import { Heading, Text } from '@/components/ui/typography';
import { useTranslation } from '@/lib/i18n';

export default function ConfirmPassword() {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors, reset } = useForm({ password: '' });
    const [showPassword, setShowPassword] = React.useState(false);

    const onSubmit = (event: React.FormEvent) => {
        event.preventDefault();
        post('/confirm-password', {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout variant="centered">
            <Head title={t('Confirm password')} />

            <div className={authPage.page}>
                <div className={authPage.intro}>
                    <Heading level={1} size="headline-1">
                        {t('Confirm password')}
                    </Heading>
                    <Text size="body-md" tone="muted">
                        {t('For security, enter your password again to continue.')}
                    </Text>
                </div>

                <form onSubmit={onSubmit} className={authPage.form}>
                    <FormField label={t('Password')} required error={errors.password}>
                        <Input
                            id="password"
                            type={showPassword ? 'text' : 'password'}
                            value={data.password}
                            onChange={(event) => setData('password', event.target.value)}
                            placeholder={t('Enter password')}
                            autoComplete="current-password"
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

                    <Button type="submit" size="lg" loading={processing} className={authPage.submit}>
                        {t('Confirm')}
                    </Button>
                </form>

                <Link href="/" className={authPage.back}>
                    <ArrowLeft aria-hidden="true" />
                    {t('Back to store')}
                </Link>
            </div>
        </AuthLayout>
    );
}
