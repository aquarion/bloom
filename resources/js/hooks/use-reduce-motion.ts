import { useSyncExternalStore } from 'react';

const query = '(prefers-reduced-motion: reduce)';

const subscribe = (callback: () => void): (() => void) => {
    const mql = window.matchMedia(query);
    mql.addEventListener('change', callback);

    return () => mql.removeEventListener('change', callback);
};

const getSnapshot = (): boolean => window.matchMedia(query).matches;

export type ReduceMotionPreference = 'system' | 'on' | 'off';

/**
 * Resolves the user's setting; 'system' follows the OS "reduce motion" preference.
 */
export function useReduceMotion(preference: ReduceMotionPreference): boolean {
    const osPrefers = useSyncExternalStore(subscribe, getSnapshot, () => false);

    return preference === 'system' ? osPrefers : preference === 'on';
}
