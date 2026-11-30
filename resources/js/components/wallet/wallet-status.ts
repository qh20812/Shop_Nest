import type { BadgeTone } from '@/components/ui/badge';

import type { TopupStatus, WithdrawalStatus } from './types';

export const topupStatusTones: Record<TopupStatus, BadgeTone> = {
    pending: 'warning',
    transferred: 'accent',
    approved: 'success',
    rejected: 'danger',
    expired: 'neutral',
};

export const topupStatusKeys: Record<TopupStatus, string> = {
    pending: 'Waiting for transfer',
    transferred: 'Reported as transferred',
    approved: 'Approved',
    rejected: 'Rejected',
    expired: 'Expired',
};

export const withdrawalStatusTones: Record<WithdrawalStatus, BadgeTone> = {
    pending: 'warning',
    paid: 'success',
    rejected: 'danger',
    cancelled: 'neutral',
};

export const withdrawalStatusKeys: Record<WithdrawalStatus, string> = {
    pending: 'Waiting for transfer',
    paid: 'Paid',
    rejected: 'Rejected',
    cancelled: 'Cancelled',
};

export const transactionTypeKeys: Record<string, string> = {
    top_up: 'Top up',
    purchase: 'Order payment',
    refund: 'Refund',
    promotion_budget: 'Promotion budget',
    promotion_refund: 'Promotion budget refund',
    adjustment: 'Adjustment',
    migration: 'Wallet migration',
    earning: 'Order earning',
    earning_reversal: 'Earning reversal',
    withdrawal: 'Withdrawal',
    withdrawal_refund: 'Withdrawal returned',
};
