import { router } from '@inertiajs/react';
import * as React from 'react';

export type FilterValue = string | number | boolean | null | Array<string | number | boolean | null>;

export type ActiveFiltersData = {
    search?: string | null;
    category_ids?: number[] | null;
    brand_ids?: number[] | null;
    price_min?: number | null;
    price_max?: number | null;
    rating_min?: number | null;
    states?: string[] | null;
    sort?: string;
    page?: number;
};

export function cleanParams(filters: ActiveFiltersData, query?: string | null, page?: number): Record<string, FilterValue> {
    const search = filters.search !== undefined && filters.search !== null ? filters.search : query;
    const merged: ActiveFiltersData = { ...filters, search: search || undefined, page };
    const params: Record<string, FilterValue> = {};

    Object.entries(merged).forEach(([key, value]) => {
        if (value === null || value === undefined || value === '') {
            return;
        }

        if (Array.isArray(value) && value.length === 0) {
            return;
        }

        params[key] = value as FilterValue;
    });

    return params;
}

export function useProductFilters(endpoint: string, activeFilters: ActiveFiltersData, query?: string | null) {
    const updateFilters = React.useCallback(
        (partial: Partial<ActiveFiltersData>, page?: number) => {
            router.get(endpoint, cleanParams({ ...activeFilters, ...partial }, query, page), {
                preserveScroll: true,
                preserveState: true,
            });
        },
        [activeFilters, endpoint, query],
    );

    return { updateFilters };
}
