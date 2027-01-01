import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { postInBackground } from '@/lib/postInBackground';
import type { FeedMode } from '@/types/feed';
import type * as FeedModeTipModule from './useFeedModeTip';

vi.mock('@/lib/postInBackground', () => ({ postInBackground: vi.fn() }));

// A fresh copy for each test, as the hook remembers what this tab played.
let useFeedModeTip: typeof FeedModeTipModule.useFeedModeTip;

const play = (mode: FeedMode, savedMode: FeedMode | null) =>
    renderHook(() => useFeedModeTip(mode, savedMode));

beforeEach(async () => {
    vi.resetModules();
    vi.mocked(postInBackground).mockClear();
    ({ useFeedModeTip } = await import('./useFeedModeTip'));
    vi.useFakeTimers();
});

afterEach(() => {
    vi.useRealTimers();
});

describe('useFeedModeTip', () => {
    it('shows the tip and saves the mode the first time', () => {
        const { result } = play('standard', null);

        expect(result.current.visible).toBe(true);
        expect(postInBackground).toHaveBeenCalledWith(
            '/settings/feed/last-mode',
            { mode: 'standard' },
        );
    });

    it('stays hidden when the saved mode is opened again', () => {
        const { result } = play('sequential', 'sequential');

        expect(result.current.visible).toBe(false);
    });

    it('shows the tip on every switch, even if the saved mode is out of date', () => {
        play('sequential', 'sequential').unmount();
        play('standard', 'sequential').unmount();

        // As when the menu prefetched this page before the switch to standard.
        const { result } = play('sequential', 'sequential');

        expect(result.current.visible).toBe(true);
        expect(postInBackground).toHaveBeenLastCalledWith(
            '/settings/feed/last-mode',
            { mode: 'sequential' },
        );
    });

    it('hides when dismissed', () => {
        const { result } = play('standard', null);

        act(() => result.current.dismiss());

        expect(result.current.visible).toBe(false);
    });

    it('hides by itself after a while', () => {
        const { result } = play('standard', null);

        act(() => vi.advanceTimersByTime(10_000));

        expect(result.current.visible).toBe(false);
    });
});
