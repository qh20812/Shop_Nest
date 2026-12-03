import '../css/app.css';

import './bootstrap';

import { ViewportSync } from '@/components/layout/ViewportSync';
import { Toaster, ToastProvider } from '@/components/ui/toaster';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';

import { mountFlashToasts, type FlashMessages } from '@/lib/flash-toasts';
import { setGlobalTranslations } from '@/lib/i18n';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';
createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')) as unknown as Promise<ComponentType>,
    setup({ el, App, props }) {
        const root = createRoot(el);
        const initialProps = props.initialPage.props as { flash?: FlashMessages; translations?: Record<string, unknown> };

        setGlobalTranslations(initialProps.translations);
        mountFlashToasts(initialProps.flash);

        root.render(
            <ToastProvider>
                <ViewportSync />
                <App {...props} />
                <Toaster />
            </ToastProvider>,
        );
    },
    progress: {
        color: 'var(--sn-color-accent)',
    },
});

// This will set light / dark mode on load...
// initializeTheme();
