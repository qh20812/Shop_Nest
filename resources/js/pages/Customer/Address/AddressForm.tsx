import axios from 'axios';
import * as React from 'react';

import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import Combobox from '@/components/ui/combobox';
import { FormField } from '@/components/ui/form-field';
import Input from '@/components/ui/input';
import PhoneField from '@/components/ui/phone-field';
import { useTranslation } from '@/lib/i18n';

import styles from '../customer.module.css';

export interface Division {
    id: number;
    name: string;
    code?: string;
}

export interface AddressFormValue {
    name: string;
    phone: string;
    phone_country: string;
    address: string;
    province_id: string;
    ward_id: string;
    is_default: boolean;
}

type AddressFormProps = {
    value: AddressFormValue;
    onChange: (value: AddressFormValue) => void;
    provinces: Division[];
    initialWards?: Division[];
    initialProvinceId?: string;
    errors?: Record<string, string>;
    processing?: boolean;
    submitLabel?: string;
    phoneHint?: React.ReactNode;
    onSubmit: (event: React.FormEvent) => void;
    onCancel: () => void;
};

export function AddressForm({
    value,
    onChange,
    provinces,
    initialWards = [],
    initialProvinceId,
    errors = {},
    processing = false,
    submitLabel,
    phoneHint,
    onSubmit,
    onCancel,
}: AddressFormProps) {
    const { t } = useTranslation();
    const resolvedSubmitLabel = submitLabel ?? t('Save address');
    const [wards, setWards] = React.useState<Division[]>(initialWards);
    const [loadingWards, setLoadingWards] = React.useState(false);

    React.useEffect(() => {
        if (!value.province_id) {
            setWards([]);
            return;
        }

        if (value.province_id === initialProvinceId && initialWards.length > 0) {
            setWards(initialWards);
            return;
        }

        let active = true;
        setLoadingWards(true);

        axios
            .get(`/user/addresses/wards/${value.province_id}`)
            .then((response) => {
                if (active) {
                    setWards(response.data?.data ?? []);
                }
            })
            .catch(() => {
                if (active) {
                    setWards([]);
                }
            })
            .finally(() => {
                if (active) {
                    setLoadingWards(false);
                }
            });

        return () => {
            active = false;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [value.province_id]);

    const update = (partial: Partial<AddressFormValue>) => onChange({ ...value, ...partial });

    const isValid = Boolean(value.name.trim() && value.phone.trim() && value.address.trim() && value.province_id && value.ward_id);

    return (
        <form onSubmit={onSubmit} className={styles.formStack}>
            <div className={styles.addressFormGrid}>
                <FormField label={t('Recipient name')} required error={errors.name}>
                    <Input
                        value={value.name}
                        onChange={(event) => update({ name: event.target.value })}
                        placeholder={t('e.g. Nguyen Thu Ha')}
                        autoComplete="name"
                        invalid={Boolean(errors.name)}
                        required
                    />
                </FormField>

                <FormField label={t('Phone number')} required error={errors.phone} hint={phoneHint}>
                    <PhoneField
                        country={value.phone_country || 'VN'}
                        local={value.phone}
                        onChange={(next) => update({ phone_country: next.country, phone: next.local })}
                        invalid={Boolean(errors.phone)}
                        required
                    />
                </FormField>
            </div>

            <FormField label={t('Address')} required error={errors.address} hint={t('House number, street, building, delivery notes.')}>
                <Input
                    value={value.address}
                    onChange={(event) => update({ address: event.target.value })}
                    placeholder={t('e.g. 12 Nguyen Hue street')}
                    autoComplete="street-address"
                    invalid={Boolean(errors.address)}
                    required
                />
            </FormField>

            <div className={styles.addressFormGrid}>
                <FormField label={t('Province/City')} required error={errors.province_id}>
                    <Combobox
                        value={value.province_id}
                        onChange={(provinceId) => update({ province_id: provinceId, ward_id: '' })}
                        options={provinces.map((province) => ({ value: String(province.id), label: province.name }))}
                        placeholder={t('Select province/city')}
                        searchPlaceholder={t('Search province/city')}
                        emptyMessage={t('No results')}
                        invalid={Boolean(errors.province_id)}
                        required
                    />
                </FormField>

                <FormField label={t('Ward')} required error={errors.ward_id}>
                    <Combobox
                        key={value.province_id || 'ward'}
                        value={value.ward_id}
                        onChange={(wardId) => update({ ward_id: wardId })}
                        options={wards.map((ward) => ({ value: String(ward.id), label: ward.name }))}
                        placeholder={t('Select ward')}
                        searchPlaceholder={t('Search ward')}
                        emptyMessage={t('No results')}
                        disabled={!value.province_id || loadingWards}
                        loading={loadingWards}
                        invalid={Boolean(errors.ward_id)}
                        required
                    />
                </FormField>
            </div>

            <Checkbox
                checked={value.is_default}
                onCheckedChange={(checked) => update({ is_default: checked === true })}
                label={t('Set as default address')}
                description={t('ShopNest will use this address for your next checkout.')}
            />

            <div className={styles.formFooter}>
                <Button type="button" variant="secondary" onClick={onCancel} disabled={processing}>
                    {t('Cancel')}
                </Button>
                <Button type="submit" loading={processing} disabled={!isValid}>
                    {resolvedSubmitLabel}
                </Button>
            </div>
        </form>
    );
}

export default AddressForm;
