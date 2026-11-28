/**
 * Day helpers for the 1-1 chat thread. Dates come from the message payload
 * that already exists; nothing is inferred about read state or delivery.
 */

export function chatDayKey(iso?: string | null): string {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return `${date.getFullYear()}-${date.getMonth()}-${date.getDate()}`;
}

export function formatChatDay(iso: string, todayLabel: string, yesterdayLabel: string, locale: string): string {
    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    const today = new Date();
    const yesterday = new Date();
    yesterday.setDate(today.getDate() - 1);

    if (date.toDateString() === today.toDateString()) {
        return todayLabel;
    }

    if (date.toDateString() === yesterday.toDateString()) {
        return yesterdayLabel;
    }

    return date.toLocaleDateString(locale === 'vi' ? 'vi-VN' : 'en-GB');
}
