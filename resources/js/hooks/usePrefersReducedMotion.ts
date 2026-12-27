import { useSyncExternalStore } from 'react';

const QUERY = '(prefers-reduced-motion: reduce)';

function subscribe(callback: () => void) {
    const mediaQuery = window.matchMedia(QUERY);

    mediaQuery.addEventListener('change', callback);

    return () => mediaQuery.removeEventListener('change', callback);
}

function getSnapshot(): boolean {
    return window.matchMedia(QUERY).matches;
}

function getServerSnapshot(): boolean {
    return false;
}

/** Whether the visitor has asked their device for less motion, kept up to date if they change it. */
export function usePrefersReducedMotion(): boolean {
    return useSyncExternalStore(subscribe, getSnapshot, getServerSnapshot);
}
