import { act, renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { usePrefersReducedMotion } from './usePrefersReducedMotion';

afterEach(() => vi.restoreAllMocks());

describe('usePrefersReducedMotion', () => {
    it('follows the device setting, including when it changes', () => {
        let matches = false;
        const listeners = new Set<() => void>();
        const matchMedia = vi.spyOn(window, 'matchMedia').mockImplementation(
            () =>
                ({
                    get matches() {
                        return matches;
                    },
                    addEventListener: (_: string, listener: () => void) =>
                        listeners.add(listener),
                    removeEventListener: (_: string, listener: () => void) =>
                        listeners.delete(listener),
                }) as unknown as MediaQueryList,
        );

        const { result, unmount } = renderHook(() => usePrefersReducedMotion());

        expect(matchMedia).toHaveBeenCalledWith(
            '(prefers-reduced-motion: reduce)',
        );
        expect(result.current).toBe(false);

        act(() => {
            matches = true;
            listeners.forEach((listener) => listener());
        });

        expect(result.current).toBe(true);

        unmount();

        expect(listeners.size).toBe(0);
    });
});
