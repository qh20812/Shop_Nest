import { Head, useForm, usePage } from '@inertiajs/react';
import { Camera, Save } from 'lucide-react';
import * as React from 'react';

import { SettingsShell } from '@/components/layout/SettingsShell';
import Avatar from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { FormField } from '@/components/ui/form-field';
import { IconButton } from '@/components/ui/icon-button';
import Input from '@/components/ui/input';
import PhoneField from '@/components/ui/phone-field';
import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';

import type { SettingsScope } from './SettingsTabs';
import styles from './settings.module.css';

interface UserModel {
    id: number;
    username: string;
    first_name: string | null;
    last_name: string | null;
    email: string;
    phone_number: string | null;
    phone_country?: string | null;
    phone_local?: string | null;
    avatar?: string | null;
    avatar_url?: string | null;
}

interface PageProps extends Record<string, unknown> {
    user: UserModel;
    mustVerifyEmail?: boolean;
    status?: string;
    errors?: Record<string, string>;
    settingsScope?: SettingsScope;
    settingsBaseUrl?: string;
}

interface SettingsProfileForm {
    username: string;
    first_name: string;
    last_name: string;
    email: string;
    phone_country: string;
    phone_number: string;
    avatar: File | null;
    remove_avatar: boolean;
    _method: string;
}

export default function SettingsProfile() {
    const { t } = useTranslation();
    const { user, settingsScope = 'account', settingsBaseUrl = '/settings' } = usePage<PageProps>().props;
    const [avatarPreview, setAvatarPreview] = React.useState<string | null>(null);
    const fileInputRef = React.useRef<HTMLInputElement | null>(null);

    const { data, setData, post, processing, errors, recentlySuccessful } = useForm<SettingsProfileForm>({
        username: user.username,
        first_name: user.first_name ?? '',
        last_name: user.last_name ?? '',
        email: user.email,
        phone_country: user.phone_country ?? 'VN',
        phone_number: user.phone_local ?? user.phone_number ?? '',
        avatar: null as File | null,
        remove_avatar: false,
        _method: 'PATCH',
    });

    React.useEffect(
        () => () => {
            if (avatarPreview?.startsWith('blob:')) {
                URL.revokeObjectURL(avatarPreview);
            }
        },
        [avatarPreview],
    );

    const handleAvatarChange = (event: React.ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0] ?? null;
        setData('avatar', file);
        setData('remove_avatar', file === null);
        setAvatarPreview(file ? URL.createObjectURL(file) : null);
        event.target.value = '';
    };

    const handleSubmit = (event: React.FormEvent) => {
        event.preventDefault();
        post(`${settingsBaseUrl}/profile`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setAvatarPreview(null);
            },
        });
    };

    return (
        <SettingsShell
            scope={settingsScope}
            basePath={settingsBaseUrl}
            title={t('Profile')}
            description={t('This information is shown to shops and used for delivery contact.')}
        >
            <Head title={t('Profile settings')} />

            <div className={styles.stack}>
                <form onSubmit={handleSubmit} className={styles.grid}>
                    <Card padding="lg" className={cx(styles.avatarCard, styles.avatarCol)}>
                        <Avatar
                            src={avatarPreview ?? user.avatar_url}
                            name={`${data.last_name} ${data.first_name}`.trim() || data.username}
                            size={112}
                        />
                        <input ref={fileInputRef} type="file" accept="image/*" className={styles.hiddenInput} onChange={handleAvatarChange} />
                        <IconButton label={t('Choose profile photo')} variant="secondary" size="md" onClick={() => fileInputRef.current?.click()}>
                            <Camera aria-hidden="true" />
                        </IconButton>
                        <span className={styles.avatarHint}>{t('JPG, PNG or GIF. Maximum 2MB.')}</span>
                        {errors.avatar ? (
                            <span role="alert" className={styles.avatarError}>
                                {errors.avatar}
                            </span>
                        ) : null}
                        {data.username ? (
                            <div className={styles.avatarDivider}>
                                <span className={styles.avatarUsername}>@{data.username}</span>
                            </div>
                        ) : null}
                    </Card>

                    <Card padding="lg" className={cx(styles.cardStack, styles.formCol)}>
                        <div className={styles.formGrid}>
                            <FormField label={t('Username')} error={errors.username} hint={t('Cannot be changed after the account is created.')}>
                                <Input value={data.username} disabled autoComplete="username" />
                            </FormField>

                            <FormField label={t('Last name')} required error={errors.last_name}>
                                <Input
                                    value={data.last_name}
                                    onChange={(event) => setData('last_name', event.target.value)}
                                    autoComplete="family-name"
                                    invalid={Boolean(errors.last_name)}
                                    required
                                />
                            </FormField>

                            <FormField label={t('First name')} required error={errors.first_name}>
                                <Input
                                    value={data.first_name}
                                    onChange={(event) => setData('first_name', event.target.value)}
                                    autoComplete="given-name"
                                    invalid={Boolean(errors.first_name)}
                                    required
                                />
                            </FormField>

                            <FormField label={t('Email')} required error={errors.email}>
                                <Input
                                    type="email"
                                    value={data.email}
                                    onChange={(event) => setData('email', event.target.value)}
                                    autoComplete="email"
                                    invalid={Boolean(errors.email)}
                                    required
                                />
                            </FormField>

                            <FormField label={t('Phone number')} error={errors.phone_number}>
                                <PhoneField
                                    country={data.phone_country}
                                    local={data.phone_number}
                                    onChange={(value) => {
                                        setData('phone_country', value.country);
                                        setData('phone_number', value.local);
                                    }}
                                    invalid={Boolean(errors.phone_number)}
                                />
                            </FormField>
                        </div>

                        <div className={styles.formFooter}>
                            {recentlySuccessful ? <span className={styles.formStatus}>{t('Changes saved.')}</span> : null}
                            <Button type="submit" leftIcon={Save} loading={processing}>
                                {t('Save changes')}
                            </Button>
                        </div>
                    </Card>
                </form>
            </div>
        </SettingsShell>
    );
}
