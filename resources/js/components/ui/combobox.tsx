import {
    Combobox as HeadlessCombobox,
    ComboboxButton,
    ComboboxInput,
    ComboboxOption,
    ComboboxOptions,
} from '@headlessui/react';
import { Check, ChevronDown, Loader2, X } from 'lucide-react';
import * as React from 'react';

import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';

export type ComboboxOption = {
    value: string;
    label: string;
    description?: string;
    keywords?: string;
    disabled?: boolean;
};

type ComboboxSurface = 'content' | 'glass';

type ComboboxProps = {
    options: ComboboxOption[];
    value: string;
    onChange: (value: string) => void;
    id?: string;
    name?: string;
    placeholder?: string;
    searchPlaceholder?: string;
    emptyMessage?: string;
    loading?: boolean;
    disabled?: boolean;
    invalid?: boolean;
    required?: boolean;
    clearable?: boolean;
    surface?: ComboboxSurface;
    className?: string;
    searchUrl?: string;
    debounceMs?: number;
    minChars?: number;
    'aria-label'?: string;
    'aria-describedby'?: string;
};

const normalize = (value: string): string =>
    value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();

const optionSearchText = (option: ComboboxOption): string => normalize(`${option.label} ${option.keywords ?? ''}`);

export function Combobox({
    options,
    value,
    onChange,
    id,
    name,
    placeholder,
    searchPlaceholder,
    emptyMessage,
    loading = false,
    disabled = false,
    invalid = false,
    required = false,
    clearable = false,
    surface = 'content',
    className,
    searchUrl,
    debounceMs = 250,
    minChars = 0,
    'aria-label': ariaLabel,
    'aria-describedby': ariaDescribedBy,
}: ComboboxProps) {
    const { t } = useTranslation();
    const inputRef = React.useRef<HTMLInputElement>(null);
    const [query, setQuery] = React.useState('');
    const [panelWidth, setPanelWidth] = React.useState<number | undefined>(undefined);
    const [remoteOptions, setRemoteOptions] = React.useState<ComboboxOption[] | null>(null);
    const [remoteLoading, setRemoteLoading] = React.useState(false);
    const [pickedOption, setPickedOption] = React.useState<ComboboxOption | null>(null);

    const selected = React.useMemo(
        () =>
            options.find((option) => option.value === value) ??
            remoteOptions?.find((option) => option.value === value) ??
            (pickedOption && pickedOption.value === value ? pickedOption : null),
        [options, remoteOptions, pickedOption, value],
    );

    const measureWidth = React.useCallback(() => {
        setPanelWidth(inputRef.current?.getBoundingClientRect().width);
    }, []);

    React.useEffect(() => {
        if (!searchUrl) {
            setRemoteOptions(null);
            setRemoteLoading(false);

            return;
        }

        const trimmed = query.trim();

        if (trimmed === '' || trimmed.length < minChars) {
            setRemoteOptions(null);
            setRemoteLoading(false);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            setRemoteLoading(true);

            void fetch(`${searchUrl}${searchUrl.includes('?') ? '&' : '?'}search=${encodeURIComponent(trimmed)}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((response) => (response.ok ? response.json() : Promise.reject(response)))
                .then((payload: { data?: ComboboxOption[] } | ComboboxOption[]) => {
                    setRemoteOptions(Array.isArray(payload) ? payload : (payload.data ?? []));
                })
                .catch((error: unknown) => {
                    if (!(error instanceof DOMException && error.name === 'AbortError')) {
                        setRemoteOptions([]);
                    }
                })
                .finally(() => setRemoteLoading(false));
        }, debounceMs);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [query, searchUrl, debounceMs, minChars]);

    const activeOptions = searchUrl && remoteOptions !== null ? remoteOptions : options;

    const filteredOptions = React.useMemo(() => {
        if (searchUrl) {
            const combined = selected && !activeOptions.some((option) => option.value === selected.value) ? [selected, ...activeOptions] : activeOptions;

            return combined;
        }

        const needle = normalize(query);

        if (needle === '') {
            return activeOptions;
        }

        return activeOptions.filter((option) => optionSearchText(option).includes(needle));
    }, [activeOptions, query, searchUrl, selected]);

    const isLoading = loading || remoteLoading;

    return (
        <HeadlessCombobox
            value={selected}
            onChange={(option: ComboboxOption | null) => {
                setPickedOption(option);
                onChange(option?.value ?? '');
                setQuery('');
            }}
            by="value"
            disabled={disabled}
            invalid={invalid}
            nullable
            onClose={() => setQuery('')}
        >
            <div
                className={cx('sn-combobox', surface === 'glass' ? 'sn-combobox--glass' : 'sn-combobox--content', className)}
                data-disabled={disabled ? 'true' : undefined}
            >
                {name ? <input type="hidden" name={name} value={value} /> : null}
                <div className="sn-combobox__control">
                    <ComboboxInput
                        ref={inputRef}
                        id={id}
                        onFocus={measureWidth}
                        onClick={measureWidth}
                        onChange={(event) => setQuery(event.target.value)}
                        displayValue={(option: ComboboxOption | null) => option?.label ?? ''}
                        placeholder={searchPlaceholder ?? placeholder}
                        className="sn-input sn-combobox__input"
                        autoComplete="off"
                        required={required}
                        aria-label={ariaLabel}
                        aria-describedby={ariaDescribedBy}
                        aria-invalid={invalid || undefined}
                    />

                    {clearable && value !== '' && !disabled ? (
                        <button
                            type="button"
                            className="sn-combobox__clear"
                            aria-label={t('Clear selection')}
                            onClick={() => {
                                onChange('');
                                setQuery('');
                            }}
                        >
                            <X aria-hidden="true" />
                        </button>
                    ) : null}

                    <ComboboxButton className="sn-combobox__button" aria-label={ariaLabel ?? t('Open options')}>
                        <ChevronDown aria-hidden="true" />
                    </ComboboxButton>
                </div>

                <ComboboxOptions
                    anchor={{ to: 'bottom start', gap: 6, padding: 8 }}
                    portal
                    transition={false}
                    className="sn-combobox__panel"
                    style={
                        {
                            ...(panelWidth ? { minWidth: panelWidth } : {}),
                            '--anchor-max-height': '16rem',
                        } as React.CSSProperties
                    }
                >
                    {isLoading ? (
                        <div className="sn-combobox__status">
                            <Loader2 aria-hidden="true" className="sn-combobox__spinner" />
                            <span>{searchPlaceholder ?? placeholder ?? t('Loading...')}</span>
                        </div>
                    ) : filteredOptions.length === 0 ? (
                        <div className="sn-combobox__status">{emptyMessage ?? t('No results')}</div>
                    ) : (
                        filteredOptions.map((option) => (
                            <ComboboxOption
                                key={option.value}
                                value={option}
                                disabled={option.disabled}
                                className="sn-combobox__option"
                            >
                                {({ selected: isSelected }) => (
                                    <>
                                        <span className="sn-combobox__option-copy">
                                            <span className="sn-combobox__option-label">{option.label}</span>
                                            {option.description ? (
                                                <span className="sn-combobox__option-description">{option.description}</span>
                                            ) : null}
                                        </span>
                                        {isSelected ? <Check aria-hidden="true" className="sn-combobox__option-check" /> : null}
                                    </>
                                )}
                            </ComboboxOption>
                        ))
                    )}
                </ComboboxOptions>
            </div>
        </HeadlessCombobox>
    );
}

export type { ComboboxProps, ComboboxSurface };
export default Combobox;
