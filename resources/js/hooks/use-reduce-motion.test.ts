import { renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { useReduceMotion } from './use-reduce-motion';

const mockOs = (matches: boolean) =>
    vi.spyOn(window, 'matchMedia').mockImplementation(
        () =>
            ({
                matches,
                addEventListener: vi.fn(),
                removeEventListener: vi.fn(),
            }) as unknown as MediaQueryList,
    );

describe('useReduceMotion', () => {
    afterEach(() => vi.restoreAllMocks());

    it('follows the OS setting when the preference is system', () => {
        mockOs(true);
        expect(renderHook(() => useReduceMotion('system')).result.current).toBe(
            true,
        );
        mockOs(false);
        expect(renderHook(() => useReduceMotion('system')).result.current).toBe(
            false,
        );
    });

    it('lets the preference override the OS in both directions', () => {
        mockOs(true);
        expect(renderHook(() => useReduceMotion('off')).result.current).toBe(
            false,
        );
        mockOs(false);
        expect(renderHook(() => useReduceMotion('on')).result.current).toBe(
            true,
        );
    });
});
