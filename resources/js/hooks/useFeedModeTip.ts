import { useEffect, useState } from 'react';
import { getCookie, setCookie } from '@/lib/cookies';
import type { FeedMode } from '@/types/feed';

// Also read by FeedController, so that /feed opens the mode played last.
const FEED_MODE_COOKIE = 'feed_mode';
const TIP_DURATION_MS = 10_000;

/**
 * Remembers the mode being played, and shows a tip for a while when it isn't the
 * one this browser played last. Hides by itself, as nobody may be there to close it.
 */
export function useFeedModeTip(mode: FeedMode) {
    const [visible, setVisible] = useState(
        () => getCookie(FEED_MODE_COOKIE) !== mode,
    );

    useEffect(() => {
        setCookie(FEED_MODE_COOKIE, mode);

        const timer = setTimeout(() => setVisible(false), TIP_DURATION_MS);

        return () => clearTimeout(timer);
    }, [mode]);

    return { visible, dismiss: () => setVisible(false) };
}
