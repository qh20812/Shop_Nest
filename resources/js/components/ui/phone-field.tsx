import { getCountries, getCountryCallingCode, parsePhoneNumberFromString, type CountryCode } from 'libphonenumber-js';
import * as React from 'react';

import { useTranslation } from '@/lib/i18n';

import Combobox from './combobox';
import Input from './input';

type PhoneFieldProps = {
    country: string;
    local: string;
    onChange: (value: { country: string; local: string }) => void;
    id?: string;
    disabled?: boolean;
    invalid?: boolean;
    required?: boolean;
    'aria-describedby'?: string;
};

const DEFAULT_COUNTRY: CountryCode = 'VN';

export function PhoneField({
    country,
    local,
    onChange,
    id,
    disabled = false,
    invalid = false,
    required = false,
    'aria-describedby': ariaDescribedBy,
}: PhoneFieldProps) {
    const { t, locale } = useTranslation();

    const countryOptions = React.useMemo(() => {
        const displayNames = typeof Intl !== 'undefined' && 'DisplayNames' in Intl ? new Intl.DisplayNames([locale], { type: 'region' }) : null;

        return getCountries()
            .map((code) => {
                const callingCode = getCountryCallingCode(code);

                return {
                    value: code,
                    label: `${displayNames?.of(code) ?? code} +${callingCode}`,
                    keywords: `${code} +${callingCode}`,
                };
            })
            .sort((left, right) => left.label.localeCompare(right.label, locale));
    }, [locale]);

    React.useEffect(() => {
        if (!local.startsWith('+')) {
            return;
        }

        const parsed = parsePhoneNumberFromString(local);

        if (parsed?.country) {
            onChange({ country: parsed.country, local: parsed.nationalNumber });
        }
    }, [local, onChange]);

    const selectedCountry = (countryOptions.some((option) => option.value === country) ? country : DEFAULT_COUNTRY) as CountryCode;

    return (
        <div className="sn-phone-field">
            <Combobox
                value={selectedCountry}
                onChange={(value) => onChange({ country: value, local })}
                options={countryOptions}
                aria-label={t('Country code')}
                placeholder={t('Country code')}
                searchPlaceholder={t('Search country')}
                emptyMessage={t('No results')}
                disabled={disabled}
                required={required}
            />

            <Input
                id={id}
                type="tel"
                inputMode="tel"
                autoComplete="tel-national"
                value={local}
                onChange={(event) => onChange({ country: selectedCountry, local: event.target.value.replace(/[^0-9 ]/g, '') })}
                placeholder={selectedCountry === 'VN' ? '0912 345 678' : t('Phone number')}
                disabled={disabled}
                invalid={invalid}
                required={required}
                aria-describedby={ariaDescribedBy}
            />
        </div>
    );
}

export type { PhoneFieldProps };
export default PhoneField;
