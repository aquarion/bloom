import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { getCookie } from '@/lib/cookies';
import type { FeedMode } from '@/types/feed';
import { useFeedModeTip } from './useFeedModeTip';

const play = (mode: FeedMode) => renderHook(() => useFeedModeTip(mode));

beforeEach(() => {
    vi.useFakeTimers();
    // biome-ignore lint/suspicious/noDocumentCookie: clears what the last test set
    document.cookie = 'feed_mode=;path=/;max-age=0';
});

afterEach(() => {
    vi.useRealTimers();
});

describe('useFeedModeTip', () => {
    it('shows the tip and remembers the mode the first time', () => {
        const { result } = play('standard');

        expect(result.current.visible).toBe(true);
        expect(getCookie('feed_mode')).toBe('standard');
    });

    it('stays hidden when the same mode is opened again', () => {
        play('standard').unmount();

        expect(play('standard').result.current.visible).toBe(false);
    });

    it('shows the tip on every switch, in both directions', () => {
        play('standard').unmount();

        const keepUp = play('sequential');
        expect(keepUp.result.current.visible).toBe(true);
        keepUp.unmount();

        expect(play('standard').result.current.visible).toBe(true);
    });

    it('hides when dismissed', () => {
        const { result } = play('standard');

        act(() => result.current.dismiss());

        expect(result.current.visible).toBe(false);
    });

    it('hides by itself after a while', () => {
        const { result } = play('standard');

        act(() => vi.advanceTimersByTime(10_000));

        expect(result.current.visible).toBe(false);
    });
});
