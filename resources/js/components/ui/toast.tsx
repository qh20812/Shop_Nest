import { AlertTriangle, CheckCircle2, Info, X, XCircle } from 'lucide-react';
import * as React from 'react';

import { tGlobal } from '@/lib/i18n';

export type ToastTone = 'success' | 'error' | 'warning' | 'info';

export type ToastAction = {
    label: string;
    onClick: () => void;
};

export type ToastItem = {
    id: string;
    tone: ToastTone;
    title: string;
    description?: string;
    duration?: number;
    action?: ToastAction;
};

type LegacyToastType = 'success' | 'danger' | 'warning' | 'info' | 'error';

export type ToastInput = {
    tone?: ToastTone;
    type?: LegacyToastType;
    title: string;
    description?: string;
    message?: string;
    duration?: number;
    action?: ToastAction;
};

const DEFAULT_DURATIONS: Record<ToastTone, number> = {
    success: 4_500,
    info: 4_500,
    warning: 6_000,
    error: 8_000,
};

const MAX_TOASTS = 3;
const EXIT_DURATION = 140;

let toastItems: ToastItem[] = [];
const listeners = new Set<() => void>();
const emptySnapshot: ToastItem[] = [];

function emit(): void {
    listeners.forEach((listener) => listener());
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
}

function getSnapshot(): ToastItem[] {
    return toastItems;
}

function getServerSnapshot(): ToastItem[] {
    return emptySnapshot;
}

function createId(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return `toast-${Date.now()}-${Math.random().toString(36).slice(2, 9)}`;
}

function normalizeTone(input: ToastInput): ToastTone {
    if (input.tone) {
        return input.tone;
    }

    if (input.type === 'danger' || input.type === 'error') {
        return 'error';
    }

    return input.type ?? 'info';
}

export function dismissToast(id: string): void {
    toastItems = toastItems.filter((item) => item.id !== id);
    emit();
}

export function toast(input: ToastInput): string {
    const item: ToastItem = {
        id: createId(),
        tone: normalizeTone(input),
        title: input.title,
        description: input.description ?? input.message,
        duration: input.duration,
        action: input.action,
    };

    toastItems = [...toastItems, item].slice(-MAX_TOASTS);
    emit();

    return item.id;
}

export function useToast() {
    const items = React.useSyncExternalStore(subscribe, getSnapshot, getServerSnapshot);

    const addToast = React.useCallback((input: ToastInput) => toast(input), []);
    const removeToast = React.useCallback((id: string) => dismissToast(id), []);
    const success = React.useCallback(
        (title: string, message?: string, duration?: number) => toast({ tone: 'success', title, description: message, duration }),
        [],
    );
    const error = React.useCallback(
        (title: string, message?: string, duration?: number) => toast({ tone: 'error', title, description: message, duration }),
        [],
    );
    const warning = React.useCallback(
        (title: string, message?: string, duration?: number) => toast({ tone: 'warning', title, description: message, duration }),
        [],
    );
    const info = React.useCallback(
        (title: string, message?: string, duration?: number) => toast({ tone: 'info', title, description: message, duration }),
        [],
    );

    return { toasts: items, addToast, removeToast, success, error, warning, info, toast };
}

const toneIcons = {
    success: CheckCircle2,
    error: XCircle,
    warning: AlertTriangle,
    info: Info,
};

type ToastProps = {
    item: ToastItem;
    onClose: (id: string) => void;
};

export function Toast({ item, onClose }: ToastProps) {
    const Icon = toneIcons[item.tone];
    const duration = item.duration ?? DEFAULT_DURATIONS[item.tone];

    const [paused, setPaused] = React.useState(false);
    const [closing, setClosing] = React.useState(false);
    const remainingRef = React.useRef(duration);
    const startedAtRef = React.useRef(0);
    const timerRef = React.useRef<number | null>(null);
    const exitTimerRef = React.useRef<number | null>(null);

    const clearTimer = React.useCallback(() => {
        if (timerRef.current !== null) {
            window.clearTimeout(timerRef.current);
            timerRef.current = null;
        }
    }, []);

    const requestClose = React.useCallback(() => {
        if (closing) {
            return;
        }

        setClosing(true);
        clearTimer();
        exitTimerRef.current = window.setTimeout(() => onClose(item.id), EXIT_DURATION);
    }, [clearTimer, closing, item.id, onClose]);

    React.useEffect(() => {
        if (duration <= 0 || closing) {
            return;
        }

        if (paused) {
            clearTimer();
            remainingRef.current = Math.max(0, remainingRef.current - (Date.now() - startedAtRef.current));

            return;
        }

        startedAtRef.current = Date.now();
        timerRef.current = window.setTimeout(requestClose, remainingRef.current);

        return clearTimer;
    }, [clearTimer, closing, duration, paused, requestClose]);

    React.useEffect(() => {
        return () => {
            clearTimer();

            if (exitTimerRef.current !== null) {
                window.clearTimeout(exitTimerRef.current);
            }
        };
    }, [clearTimer]);

    const handleBlur = (event: React.FocusEvent<HTMLDivElement>) => {
        if (!event.currentTarget.contains(event.relatedTarget as Node | null)) {
            setPaused(false);
        }
    };

    const handleKeyDown = (event: React.KeyboardEvent<HTMLDivElement>) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            requestClose();
        }
    };

    return (
        <div
            role={item.tone === 'error' ? 'alert' : 'status'}
            aria-live={item.tone === 'error' ? 'assertive' : 'polite'}
            aria-atomic="true"
            tabIndex={-1}
            data-slot="toast"
            data-tone={item.tone}
            data-state={closing ? 'closed' : 'open'}
            className="sn-toast"
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
            onFocusCapture={() => setPaused(true)}
            onBlurCapture={handleBlur}
            onKeyDown={handleKeyDown}
        >
            <span className="sn-toast__icon">
                <Icon aria-hidden="true" />
            </span>

            <div className="sn-toast__body">
                <span className="sn-toast__title">{item.title}</span>
                {item.description && <span className="sn-toast__description">{item.description}</span>}
                {item.action && (
                    <button
                        type="button"
                        className="sn-toast__action"
                        onClick={() => {
                            item.action?.onClick();
                            requestClose();
                        }}
                    >
                        {item.action.label}
                    </button>
                )}
            </div>

            <button type="button" aria-label={tGlobal('Close notification')} className="sn-toast__close" onClick={requestClose}>
                <X aria-hidden="true" />
            </button>

            {duration > 0 && !closing ? (
                <span aria-hidden="true" className="sn-toast__progress">
                    <span
                        className="sn-toast__progressBar"
                        data-tone={item.tone}
                        style={{
                            animationDuration: `${duration}ms`,
                            animationPlayState: paused ? 'paused' : 'running',
                        }}
                    />
                </span>
            ) : null}
        </div>
    );
}

export function Toaster() {
    const items = React.useSyncExternalStore(subscribe, getSnapshot, getServerSnapshot);

    if (items.length === 0) {
        return null;
    }

    return (
        <div aria-label={tGlobal('Notifications')} className="sn-toaster">
            {items
                .slice()
                .reverse()
                .map((item) => (
                    <Toast key={item.id} item={item} onClose={dismissToast} />
                ))}
        </div>
    );
}

export function ToastProvider({ children }: { children: React.ReactNode }) {
    return <>{children}</>;
}
