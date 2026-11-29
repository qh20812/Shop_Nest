import { router } from '@inertiajs/react';

import { toast } from '@/components/ui/toast';
import { setGlobalTranslations } from '@/lib/i18n';

export type FlashMessages = {
    success?: string | null;
    error?: string | null;
    warning?: string | null;
};

type FlashWindow = Window & {
    __shopnestFlashToastsMounted?: boolean;
};

function showFlash(flash?: FlashMessages | null): void {
    if (!flash) {
        return;
    }

    if (flash.error) {
        toast({ tone: 'error', title: flash.error });
    }

    if (flash.warning) {
        toast({ tone: 'warning', title: flash.warning });
    }

    if (flash.success) {
        toast({ tone: 'success', title: flash.success });
    }
}

/**
 * Show session flash messages from the initial page and every Inertia visit.
 * Page components no longer need their own flash-to-toast effects.
 */
export function mountFlashToasts(initialFlash?: FlashMessages | null): void {
    if (typeof window === 'undefined') {
        return;
    }

    const globalWindow = window as FlashWindow;

    if (globalWindow.__shopnestFlashToastsMounted) {
        return;
    }

    globalWindow.__shopnestFlashToastsMounted = true;

    showFlash(initialFlash);

    router.on('success', (event) => {
        const props = event.detail.page.props as { flash?: FlashMessages; translations?: Record<string, unknown> };

        if (props.translations) {
            setGlobalTranslations(props.translations);
        }

        showFlash(props.flash);
    });
}
