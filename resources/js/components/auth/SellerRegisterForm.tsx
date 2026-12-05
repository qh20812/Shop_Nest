import { useForm } from '@inertiajs/react';
import { Store, UserRound } from 'lucide-react';
import * as React from 'react';

import authPage from '@/components/auth/auth-page.module.css';
import { Button } from '@/components/ui/button';
import { FormField } from '@/components/ui/form-field';
import Input from '@/components/ui/input';
import PhoneField from '@/components/ui/phone-field';
import { TextLink } from '@/components/ui/text-link';
import { Heading, Text } from '@/components/ui/typography';
import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';

export default function SellerRegisterForm() {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors, reset } = useForm({
        first_name: '',
        last_name: '',
        username: '',
        email: '',
        phone_country: 'VN',
        phone_number: '',
        shop_name: '',
        shop_address: '',
        password: '',
        password_confirmation: '',
    });

    React.useEffect(() => {
        return () => {
            reset('password', 'password_confirmation');
        };
    }, [reset]);

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        post(route('seller.register.store'));
    };

    return (
        <form onSubmit={submit} className={authPage.page} aria-labelledby="seller-register-title">
            <div className={authPage.intro}>
                <Heading level={1} size="headline-1" id="seller-register-title">
                    {t('Become a seller')}
                </Heading>
                <Text size="body-md" tone="muted">
                    {t('Open a shop on ShopNest and reach customers looking for the right thing for their home.')}
                </Text>
            </div>

            <section className={authPage.section}>
                <div className={authPage.sectionHead}>
                    <UserRound aria-hidden="true" className={authPage.sectionIcon} />
                    <Heading level={2} size="headline-3">
                        {t('Personal information')}
                    </Heading>
                </div>
                <div className={authPage.grid}>
                    <FormField label={t('Last name')} required error={errors.last_name}>
                        <Input
                            value={data.last_name}
                            onChange={(event) => setData('last_name', event.target.value)}
                            autoComplete="family-name"
                            invalid={Boolean(errors.last_name)}
                        />
                    </FormField>
                    <FormField label={t('First name')} required error={errors.first_name}>
                        <Input
                            value={data.first_name}
                            onChange={(event) => setData('first_name', event.target.value)}
                            autoComplete="given-name"
                            invalid={Boolean(errors.first_name)}
                        />
                    </FormField>
                    <FormField label={t('Username')} required error={errors.username}>
                        <Input
                            value={data.username}
                            onChange={(event) => setData('username', event.target.value)}
                            autoComplete="username"
                            invalid={Boolean(errors.username)}
                        />
                    </FormField>
                    <FormField label={t('Email')} required error={errors.email}>
                        <Input
                            type="email"
                            value={data.email}
                            onChange={(event) => setData('email', event.target.value)}
                            autoComplete="email"
                            invalid={Boolean(errors.email)}
                        />
                    </FormField>
                    <FormField label={t('Phone number')} required error={errors.phone_number}>
                        <PhoneField
                            country={data.phone_country}
                            local={data.phone_number}
                            onChange={(value) => {
                                setData('phone_country', value.country);
                                setData('phone_number', value.local);
                            }}
                            invalid={Boolean(errors.phone_number)}
                            required
                        />
                    </FormField>
                </div>
            </section>

            <section className={authPage.section}>
                <div className={authPage.sectionHead}>
                    <Store aria-hidden="true" className={authPage.sectionIcon} />
                    <Heading level={2} size="headline-3">
                        {t('Shop information')}
                    </Heading>
                </div>
                <FormField label={t('Shop name')} required error={errors.shop_name}>
                    <Input
                        value={data.shop_name}
                        onChange={(event) => setData('shop_name', event.target.value)}
                        placeholder={t('For example: TechNest')}
                        autoComplete="organization"
                        invalid={Boolean(errors.shop_name)}
                    />
                </FormField>
                <FormField label={t('Business address')} required error={errors.shop_address}>
                    <Input
                        value={data.shop_address}
                        onChange={(event) => setData('shop_address', event.target.value)}
                        placeholder={t('Street, ward, district, province or city')}
                        autoComplete="street-address"
                        invalid={Boolean(errors.shop_address)}
                    />
                </FormField>
            </section>

            <section className={authPage.section}>
                <div className={authPage.sectionHead}>
                    <Heading level={2} size="headline-3">
                        {t('Security')}
                    </Heading>
                </div>
                <div className={authPage.grid}>
                    <FormField label={t('Password')} required error={errors.password}>
                        <Input
                            type="password"
                            value={data.password}
                            onChange={(event) => setData('password', event.target.value)}
                            autoComplete="new-password"
                            invalid={Boolean(errors.password)}
                        />
                    </FormField>
                    <FormField label={t('Confirm password')} required error={errors.password_confirmation}>
                        <Input
                            type="password"
                            value={data.password_confirmation}
                            onChange={(event) => setData('password_confirmation', event.target.value)}
                            autoComplete="new-password"
                            invalid={Boolean(errors.password_confirmation)}
                        />
                    </FormField>
                </div>
            </section>

            <div className={authPage.actions}>
                <Button type="submit" size="lg" loading={processing} className={authPage.submit}>
                    {t('Create seller account')}
                </Button>
                <p className={cx(authPage.legal, authPage.legalCenter)}>
                    {t('By registering, you agree to the')}{' '}
                    <TextLink href={route('terms')} tone="accent" underline={false}>
                        {t('Terms of Service')}
                    </TextLink>
                    ,{' '}
                    <TextLink href={route('selling-policy')} tone="accent" underline={false}>
                        {t('Seller Policy')}
                    </TextLink>{' '}
                    {t('and')}{' '}
                    <TextLink href={route('privacy-policy')} tone="accent" underline={false}>
                        {t('Privacy Policy')}
                    </TextLink>
                    .
                </p>
            </div>
        </form>
    );
}
