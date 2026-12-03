import { useVisualViewport } from '@/hooks/useVisualViewport';

/**
 * Client-only bridge between `window.visualViewport` and the `--sn-vv-*`
 * custom properties. Rendered once from the Inertia entry.
 */
export function ViewportSync() {
    useVisualViewport();

    return null;
}

export default ViewportSync;
