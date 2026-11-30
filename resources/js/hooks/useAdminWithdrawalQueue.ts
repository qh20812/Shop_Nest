import axios from 'axios';
import { useCallback, useEffect, useRef, useState } from 'react';

import type { AdminWithdrawal, AdminWithdrawalQueueState } from '@/components/wallet/types';

import { usePolling } from './usePolling';

interface AdminQueueResponse {
    success: boolean;
    data: AdminWithdrawal[];
    pagination: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    statusCounts: Record<string, number>;
    filters: { status: string; code: string };
    server_time: string;
}

/**
 * Keeps the seller payout queue current without Inertia reloads.
 */
export function useAdminWithdrawalQueue(initial: AdminWithdrawalQueueState) {
    const [withdrawals, setWithdrawals] = useState(initial.withdrawals);
    const [statusCounts, setStatusCounts] = useState(initial.statusCounts);
    const [lastUpdatedAt, setLastUpdatedAt] = useState(initial.server_time);
    const [newIds, setNewIds] = useState<number[]>([]);

    const knownIds = useRef<Set<number>>(new Set(initial.withdrawals.data.map((withdrawal) => withdrawal.withdrawal_id)));
    const highlightTimer = useRef(0);

    useEffect(() => {
        setWithdrawals(initial.withdrawals);
        setStatusCounts(initial.statusCounts);
        setLastUpdatedAt(initial.server_time);
        setNewIds([]);
        knownIds.current = new Set(initial.withdrawals.data.map((withdrawal) => withdrawal.withdrawal_id));
    }, [initial]);

    useEffect(
        () => () => {
            window.clearTimeout(highlightTimer.current);
        },
        [],
    );

    const status = initial.filters.status || 'all';
    const code = initial.filters.code;
    const page = withdrawals.current_page;

    const refresh = useCallback(async () => {
        const { data } = await axios.get<AdminQueueResponse>('/admin/wallet-withdrawals', {
            params: {
                status,
                code: code || undefined,
                page,
            },
        });

        const fresh = data.data
            .filter((withdrawal) => !knownIds.current.has(withdrawal.withdrawal_id))
            .map((withdrawal) => withdrawal.withdrawal_id);
        data.data.forEach((withdrawal) => knownIds.current.add(withdrawal.withdrawal_id));

        setWithdrawals((previous) => ({
            ...previous,
            data: data.data,
            current_page: data.pagination.current_page,
            last_page: data.pagination.last_page,
            per_page: data.pagination.per_page,
            total: data.pagination.total,
            from: data.pagination.from,
            to: data.pagination.to,
        }));
        setStatusCounts(data.statusCounts);
        setLastUpdatedAt(data.server_time);

        if (fresh.length > 0) {
            setNewIds(fresh);
            window.clearTimeout(highlightTimer.current);
            highlightTimer.current = window.setTimeout(() => setNewIds([]), 10000);
        }
    }, [status, code, page]);

    const { refreshing, failed } = usePolling(refresh, { intervalMs: 8000 });

    const applyReviewed = useCallback(
        (reviewed: AdminWithdrawal, counts: Record<string, number>) => {
            setStatusCounts(counts);
            setWithdrawals((previous) => {
                const inFilter = status === 'all' || status === reviewed.status;
                const exists = previous.data.some((withdrawal) => withdrawal.withdrawal_id === reviewed.withdrawal_id);

                if (!inFilter) {
                    return exists
                        ? {
                              ...previous,
                              data: previous.data.filter((withdrawal) => withdrawal.withdrawal_id !== reviewed.withdrawal_id),
                              total: Math.max(0, previous.total - 1),
                          }
                        : previous;
                }

                if (exists) {
                    return {
                        ...previous,
                        data: previous.data.map((withdrawal) =>
                            withdrawal.withdrawal_id === reviewed.withdrawal_id ? reviewed : withdrawal,
                        ),
                    };
                }

                return { ...previous, data: [reviewed, ...previous.data], total: previous.total + 1 };
            });
        },
        [status],
    );

    return {
        withdrawals,
        statusCounts,
        lastUpdatedAt,
        newIds,
        refreshing,
        failed,
        refresh,
        applyReviewed,
    };
}

export default useAdminWithdrawalQueue;
