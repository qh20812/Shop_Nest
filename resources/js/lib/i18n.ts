import { usePage } from '@inertiajs/react';

interface PageProps {
    translations: Record<string, unknown>;
    locale: string;
    [key: string]: unknown;
}

export type TranslationReplacements = Record<string, string | number>;

export function useTranslation() {
    const { props } = usePage<PageProps>();
    const { translations = {}, locale = 'vi' } = props;

    const lookup = (key: string): string => {
        if (!key) return '';

        // Direct flat-key lookup
        const flat = translations[key as keyof typeof translations];
        if (typeof flat === 'string') return flat;

        // Dot-notation traversal for nested objects
        const parts = key.split('.');
        let cur: unknown = translations;
        for (const p of parts) {
            if (cur && typeof cur === 'object' && Object.prototype.hasOwnProperty.call(cur as Record<string, unknown>, p)) {
                cur = (cur as Record<string, unknown>)[p];
            } else {
                return key;
            }
        }
        return typeof cur === 'string' ? cur : key;
    };

    const t = (key: string, replacements?: TranslationReplacements): string => {
        const value = lookup(key);

        if (!replacements) {
            return value;
        }

        return Object.entries(replacements).reduce((result, [token, replacement]) => result.split(`:${token}`).join(String(replacement)), value);
    };

    return { t, locale, translations };
}

export default useTranslation;

let globalTranslations: Record<string, unknown> = {};

/**
 * Keep the non-hook translation source in sync with the current Inertia page.
 * Called once at boot and again on every successful Inertia visit.
 */
export function setGlobalTranslations(translations?: Record<string, unknown> | null): void {
    globalTranslations = translations ?? {};
}

/**
 * Non-hook translation helper for surfaces rendered outside the Inertia component tree
 * (for example the global Toaster). Falls back to the boot-time page props snapshot.
 */
export function tGlobal(key: string): string {
    try {
        // eslint-disable-next-line @typescript-eslint/no-explicit-any
        const w: any = window;
        const pageProps = w.__inertia?.page?.props ?? w.__INERTIA_PAGE?.props ?? {};
        // eslint-disable-next-line @typescript-eslint/no-explicit-any
        const translations: any = pageProps?.translations ?? (Object.keys(globalTranslations).length > 0 ? globalTranslations : {});
        if (!key) return '';

        // Direct flat-key lookup
        const flat = translations[key];
        if (typeof flat === 'string') return flat;

        // Dot-notation traversal for nested objects
        const parts = key.split('.');
        // eslint-disable-next-line @typescript-eslint/no-explicit-any
        let cur: any = translations;
        for (const p of parts) {
            if (cur && typeof cur === 'object' && Object.prototype.hasOwnProperty.call(cur, p)) {
                cur = cur[p];
            } else {
                return key;
            }
        }
        return typeof cur === 'string' ? cur : key;
    } catch (err) {
        // Fallback to key
        console.warn('tGlobal error', err);
        return key;
    }
}
