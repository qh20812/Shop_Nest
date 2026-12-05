import { Head, useForm } from '@inertiajs/react';
import { IdCard, Truck } from 'lucide-react';
import * as React from 'react';

import authPage from '@/components/auth/auth-page.module.css';
import { AuthBrandPanel } from '@/components/layout/AuthBrandPanel';
import { AuthLayout } from '@/components/layout/AuthLayout';
import { Button } from '@/components/ui/button';
import { FileDropzone } from '@/components/ui/file-dropzone';
import { FormField } from '@/components/ui/form-field';
import Input from '@/components/ui/input';
import PhoneField from '@/components/ui/phone-field';
import { Select } from '@/components/ui/select';
import { TextLink } from '@/components/ui/text-link';
import { Heading, Text } from '@/components/ui/typography';
import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';

interface FormData {
    first_name: string;
    last_name: string;
    email: string;
    password: string;
    password_confirmation: string;
    phone_number: string;
    phone_country: string;
    id_card_number: string;
    driver_license_number: string;
    vehicle_type: string;
    license_plate: string;
    id_card_front: File | null;
    id_card_back: File | null;
    driver_license_front: File | null;
}

const MAX_DOCUMENT_SIZE = 2 * 1024 * 1024;

export default function ShipperRegister() {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors, reset } = useForm<FormData>({
        first_name: '',
        last_name: '',
        email: '',
        password: '',
        password_confirmation: '',
        phone_number: '',
        phone_country: 'VN',
        id_card_number: '',
        driver_license_number: '',
        vehicle_type: '',
        license_plate: '',
        id_card_front: null,
        id_card_back: null,
        driver_license_front: null,
    });

    const [previews, setPreviews] = React.useState<{
        id_card_front?: string;
        id_card_back?: string;
        driver_license_front?: string;
    }>({});

    const handleFileChange = (field: keyof Pick<FormData, 'id_card_front' | 'id_card_back' | 'driver_license_front'>, file: File | null) => {
        setData(field, file);

        if (file) {
            const previewUrl = URL.createObjectURL(file);
            setPreviews((current) => ({ ...current, [field]: previewUrl }));
        } else {
            setPreviews((current) => ({ ...current, [field]: undefined }));
        }
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        post('/register/shipper', {
            onFinish: () => {
                reset('password', 'password_confirmation');
                Object.values(previews).forEach((url) => {
                    if (url) {
                        URL.revokeObjectURL(url);
                    }
                });
            },
        });
    };

    const renderDocument = (field: keyof Pick<FormData, 'id_card_front' | 'id_card_back' | 'driver_license_front'>, label: string) => (
        <div className={authPage.doc}>
            <span className={authPage.docLabel}>
                {label}{' '}
                <span className={authPage.docRequired} aria-hidden="true">
                    *
                </span>
            </span>
            {previews[field] && <img src={previews[field]} alt={label} className={authPage.preview} />}
            <FileDropzone
                accept="image/jpeg,image/png"
                maxSize={MAX_DOCUMENT_SIZE}
                multiple={false}
                files={data[field] ? [data[field] as File] : []}
                onFiles={(files) => handleFileChange(field, files[0] ?? null)}
                onRemove={() => handleFileChange(field, null)}
                label={label}
            />
            {errors[field] && (
                <span role="alert" className="sn-field__error">
                    {errors[field]}
                </span>
            )}
        </div>
    );

    return (
        <AuthLayout brand={<AuthBrandPanel role="shipper" />} width="wide">
            <Head title={t('Shipper registration')} />

            <div className={authPage.page}>
                <div className={authPage.intro}>
                    <Heading level={1} size="headline-1">
                        {t('Become a delivery partner')}
                    </Heading>
                    <Text size="body-md" tone="muted">
                        {t('Join the ShopNest network and receive clear delivery orders every day.')}
                    </Text>
                </div>

                <form onSubmit={submit} className={cx(authPage.form, authPage.formLoose)}>
                    <section className={authPage.section}>
                        <div className={authPage.sectionHead}>
                            <IdCard aria-hidden="true" className={authPage.sectionIcon} />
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

                    <section className={authPage.section}>
                        <div className={authPage.sectionHead}>
                            <Truck aria-hidden="true" className={authPage.sectionIcon} />
                            <Heading level={2} size="headline-3">
                                {t('Delivery information')}
                            </Heading>
                        </div>
                        <div className={authPage.grid}>
                            <FormField label={t('ID card number')} required error={errors.id_card_number}>
                                <Input
                                    value={data.id_card_number}
                                    onChange={(event) => setData('id_card_number', event.target.value)}
                                    placeholder="123456789012"
                                    invalid={Boolean(errors.id_card_number)}
                                />
                            </FormField>
                            <FormField label={t('Driver license number')} required error={errors.driver_license_number}>
                                <Input
                                    value={data.driver_license_number}
                                    onChange={(event) => setData('driver_license_number', event.target.value)}
                                    placeholder="12-34567890"
                                    invalid={Boolean(errors.driver_license_number)}
                                />
                            </FormField>
                            <FormField label={t('Vehicle type')} required error={errors.vehicle_type}>
                                <Select
                                    value={data.vehicle_type}
                                    onChange={(event) => setData('vehicle_type', event.target.value)}
                                    placeholder={t('Choose a vehicle')}
                                    options={[
                                        { value: 'Motorbike', label: t('Motorbike') },
                                        { value: 'Bicycle', label: t('Bicycle') },
                                        { value: 'Car', label: t('Car') },
                                        { value: 'Van', label: t('Van') },
                                        { value: 'Truck', label: t('Truck') },
                                    ]}
                                    invalid={Boolean(errors.vehicle_type)}
                                />
                            </FormField>
                            <FormField label={t('License plate')} required error={errors.license_plate}>
                                <Input
                                    value={data.license_plate}
                                    onChange={(event) => setData('license_plate', event.target.value)}
                                    placeholder="59A-12345"
                                    invalid={Boolean(errors.license_plate)}
                                />
                            </FormField>
                        </div>
                    </section>

                    <section className={authPage.section}>
                        <div className={cx(authPage.sectionHead, authPage.sectionHeadStack)}>
                            <Heading level={2} size="headline-3">
                                {t('Verification documents')}
                            </Heading>
                            <p className={authPage.sectionHint}>{t('Clear photos help us review faster. Maximum 2MB per image.')}</p>
                        </div>
                        <div className={authPage.docs}>
                            {renderDocument('id_card_front', t('ID card front'))}
                            {renderDocument('id_card_back', t('ID card back'))}
                            {renderDocument('driver_license_front', t('Driver license'))}
                        </div>
                    </section>

                    <div className={authPage.actions}>
                        <Button type="submit" size="lg" loading={processing} className={authPage.submit}>
                            {t('Submit application')}
                        </Button>
                        <p className={cx(authPage.legal, authPage.legalCenter)}>
                            {t('Already have an account?')}{' '}
                            <TextLink href="/login" tone="accent" underline={false}>
                                {t('Sign in')}
                            </TextLink>
                        </p>
                    </div>
                </form>
            </div>
        </AuthLayout>
    );
}
