import { useTranslation } from '@/lib/i18n';
import axios from 'axios';
import * as React from 'react';

import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import Combobox from '@/components/ui/combobox';
import { FormField } from '@/components/ui/form-field';
import Input from '@/components/ui/input';
import PhoneField from '@/components/ui/phone-field';

import styles from './commerce.module.css';

interface AddressOption {
    id: number;
    name: string;
    code: string;
}

export interface NewAddress {
    name: string;
    phone: string;
    phone_country: string;
    address: string;
    province_id: string;
    ward_id: string;
    is_default: boolean;
}

interface CheckoutAddressFormProps {
    defaultName?: string;
    defaultPhone?: string;
    phoneHint?: React.ReactNode;
    onSubmit: (address: NewAddress) => Promise<void>;
    onCancel: () => void;
}

export default function CheckoutAddressForm({ defaultName = '', defaultPhone = '', phoneHint, onSubmit, onCancel }: CheckoutAddressFormProps) {
    const { t } = useTranslation();
    const [formData, setFormData] = React.useState<NewAddress>({
        name: defaultName,
        phone: defaultPhone,
        phone_country: 'VN',
        address: '',
        province_id: '',
        ward_id: '',
        is_default: false,
    });
    const [provinces, setProvinces] = React.useState<AddressOption[]>([]);
    const [wards, setWards] = React.useState<AddressOption[]>([]);
    const [loadingProvinces, setLoadingProvinces] = React.useState(false);
    const [loadingWards, setLoadingWards] = React.useState(false);
    const [submitting, setSubmitting] = React.useState(false);

    React.useEffect(() => {
        const loadProvinces = async () => {
            setLoadingProvinces(true);
            try {
                const response = await axios.get('/user/addresses/provinces');
                setProvinces(response.data?.data ?? []);
            } catch {
                // Keep the form usable; the user can retry by reopening.
            } finally {
                setLoadingProvinces(false);
            }
        };

        loadProvinces();
    }, []);

    const loadWards = async (provinceId: string) => {
        if (!provinceId) {
            setWards([]);
            return;
        }

        setLoadingWards(true);
        try {
            const response = await axios.get(`/user/addresses/wards/${provinceId}`);
            setWards(response.data?.data ?? []);
        } catch {
            setWards([]);
        } finally {
            setLoadingWards(false);
        }
    };

    const handleSubmit = async (event: React.FormEvent) => {
        event.preventDefault();
        setSubmitting(true);

        try {
            await onSubmit(formData);
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <form onSubmit={handleSubmit} className={styles.addressForm}>
            <div className={styles.addressFormGrid}>
                <FormField label={t('Full name')} required>
                    <Input
                        value={formData.name}
                        onChange={(event) => setFormData((current) => ({ ...current, name: event.target.value }))}
                        placeholder={t('e.g. Nguyen Thu Ha')}
                        autoComplete="name"
                        required
                    />
                </FormField>
                <FormField label={t('Phone number')} required hint={phoneHint}>
                    <PhoneField
                        country={formData.phone_country}
                        local={formData.phone}
                        onChange={(value) => setFormData((current) => ({ ...current, phone_country: value.country, phone: value.local }))}
                        required
                    />
                </FormField>
            </div>

            <FormField label={t('Address')} required hint={t('House number, street, building, delivery notes.')}>
                <Input
                    value={formData.address}
                    onChange={(event) => setFormData((current) => ({ ...current, address: event.target.value }))}
                    placeholder={t('House number, street')}
                    autoComplete="street-address"
                    required
                />
            </FormField>

            <div className={styles.addressFormGrid}>
                <FormField label={t('Province/City')} required>
                    <Combobox
                        value={formData.province_id}
                        onChange={(provinceId) => {
                            setFormData((current) => ({ ...current, province_id: provinceId, ward_id: '' }));
                            setWards([]);
                            loadWards(provinceId);
                        }}
                        options={provinces.map((province) => ({ value: String(province.id), label: province.name }))}
                        placeholder={t('Select province/city')}
                        searchPlaceholder={t('Search province/city')}
                        emptyMessage={t('No results')}
                        disabled={loadingProvinces}
                        loading={loadingProvinces}
                        required
                    />
                </FormField>
                <FormField label={t('Ward')} required>
                    <Combobox
                        key={formData.province_id || 'ward'}
                        value={formData.ward_id}
                        onChange={(wardId) => setFormData((current) => ({ ...current, ward_id: wardId }))}
                        options={wards.map((ward) => ({ value: String(ward.id), label: ward.name }))}
                        placeholder={t('Select ward')}
                        searchPlaceholder={t('Search ward')}
                        emptyMessage={t('No results')}
                        disabled={!formData.province_id || loadingWards}
                        loading={loadingWards}
                        required
                    />
                </FormField>
            </div>

            <Checkbox
                checked={formData.is_default}
                onCheckedChange={(checked) => setFormData((current) => ({ ...current, is_default: checked === true }))}
                label={t('Set as default address')}
            />

            <div className={styles.addressFormActions}>
                <Button type="button" variant="secondary" onClick={onCancel} disabled={submitting}>
                    {t('Cancel')}
                </Button>
                <Button type="submit" loading={submitting}>
                    {t('Save address')}
                </Button>
            </div>
        </form>
    );
}
