import { useEffect, useState } from 'react';
import FeedSettingsController from '@/actions/App/Http/Controllers/Settings/FeedSettingsController';
import { postInBackground } from '@/lib/postInBackground';
import type { FeedMode } from '@/types/feed';

const TIP_DURATION_MS = 10_000;

// Goes before the saved mode, which is out of date on a page the menu prefetched
// before the latest switch.
let lastPlayedHere: FeedMode | null = null;

/**
 * Saves the mode being played, so that /feed opens it next time, and shows a tip
 * for a while when it isn't the one played last. Hides by itself, as nobody may
 * be there to close it.
 */
export function useFeedModeTip(mode: FeedMode, savedMode: FeedMode | null) {
    const [visible, setVisible] = useState(
        () => (lastPlayedHere ?? savedMode) !== mode,
    );

    useEffect(() => {
        lastPlayedHere = mode;
        postInBackground(FeedSettingsController.rememberMode.url(), { mode });

        const timer = setTimeout(() => setVisible(false), TIP_DURATION_MS);

        return () => clearTimeout(timer);
    }, [mode]);

    return { visible, dismiss: () => setVisible(false) };
}
