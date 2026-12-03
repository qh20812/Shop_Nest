import { useEffect } from 'react';

function keyboardOffset(viewport: VisualViewport): number {
    // Pinch-zoom changes visualViewport.height too; never treat that as a keyboard.
    if (viewport.scale > 1.01) {
        return 0;
    }

    return Math.max(0, Math.round(window.innerHeight - viewport.height - viewport.offsetTop));
}

/**
 * Publishes the visible viewport to CSS so fixed chrome (dialogs, sheets, chat)
 * can stay above the iOS virtual keyboard. Safari does not resize the layout
 * viewport when the keyboard opens, so `dvh` alone is not enough.
 */
export function useVisualViewport(): void {
    useEffect(() => {
        if (typeof window === 'undefined' || !window.visualViewport) {
            return;
        }

        const root = document.documentElement;
        const viewport = window.visualViewport;
        let frame = 0;
        let lastKeyboard = -1;

        const apply = () => {
            frame = 0;

            root.style.setProperty('--sn-vv-height', `${Math.round(viewport.height)}px`);
            root.style.setProperty('--sn-vv-top', `${Math.round(viewport.offsetTop)}px`);

            const keyboard = keyboardOffset(viewport);

            if (keyboard !== lastKeyboard) {
                lastKeyboard = keyboard;
                root.style.setProperty('--sn-keyboard-offset', `${keyboard}px`);
                root.toggleAttribute('data-keyboard-open', keyboard > 120);
            }
        };

        const schedule = () => {
            if (frame === 0) {
                frame = window.requestAnimationFrame(apply);
            }
        };

        apply();
        viewport.addEventListener('resize', schedule);
        viewport.addEventListener('scroll', schedule);
        window.addEventListener('orientationchange', schedule);
        window.addEventListener('pageshow', schedule);

        return () => {
            if (frame !== 0) {
                window.cancelAnimationFrame(frame);
            }

            viewport.removeEventListener('resize', schedule);
            viewport.removeEventListener('scroll', schedule);
            window.removeEventListener('orientationchange', schedule);
            window.removeEventListener('pageshow', schedule);
        };
    }, []);
}

export default useVisualViewport;
