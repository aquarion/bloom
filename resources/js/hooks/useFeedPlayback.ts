import { useState } from 'react';
import { useAutoAdvance } from '@/hooks/useAutoAdvance';
import type { FeedQueue } from '@/hooks/useFeedQueue';
import { useFeedTransition } from '@/hooks/useFeedTransition';

const POST_DURATION_MS = 8000;
// How soon a new post takes over from one that has already had its time.
const ARRIVAL_DELAY_MS = 100;

/**
 * Moves the feed from post to post: the timer, pausing, and what happens when
 * the queue runs out.
 */
export function useFeedPlayback({
    feedQueue,
    waitsForPosts,
    reduceMotion,
}: {
    feedQueue: FeedQueue;
    // Whether to keep the last post up once it has played, until another
    // arrives, instead of moving on to an empty screen.
    waitsForPosts: boolean;
    reduceMotion: boolean;
}) {
    const { current, queue, advance, goBack, skipTo, canGoBack } = feedQueue;
    const [paused, setPaused] = useState(false);
    const [readyForPostId, setReadyForPostId] = useState<string | null>(null);
    // `finished` is about the post on screen; `reachedEnd` is for good.
    const [finished, setFinished] = useState(false);
    const [reachedEnd, setReachedEnd] = useState(false);
    const hasNext = queue.length > 0;

    const { handleAdvance, resetCarouselProgress, ...transition } =
        useFeedTransition({
            current,
            queue,
            advance: () => {
                advance();
                setFinished(false);
            },
            onEnd: waitsForPosts
                ? () => {
                      setFinished(true);
                      setReachedEnd(true);
                  }
                : undefined,
            // Posts now always arrive asynchronously (one fetch per account),
            // so there's never a synchronously-available post to seed
            // nextBackground with here — the page falls back to `current` until
            // the first transition's onComplete populates it for real.
            initialPosts: [],
            reduceMotion,
        });

    const canMoveOn = finished ? hasNext : readyForPostId === current?.id;

    const { progress } = useAutoAdvance({
        duration: finished ? ARRIVAL_DELAY_MS : POST_DURATION_MS,
        paused: paused || !canMoveOn,
        onAdvance: handleAdvance,
    });

    // Nothing is on screen to pause until the first post arrives, and pausing
    // then would leave it sitting there unplayed.
    const nothingToPause = waitsForPosts && !current;

    const handleGoBack = () => {
        if (nothingToPause) {
            return;
        }

        goBack();
        setFinished(finished && !canGoBack);
        resetCarouselProgress();
        setPaused(true);
    };

    const togglePause = () => {
        if (!nothingToPause) {
            setPaused((p) => !p);
        }
    };

    const handleSelectPost = (postId: string) => {
        if (postId === current?.id) {
            return;
        }

        skipTo(postId);
        handleAdvance();
    };

    return {
        ...transition,
        handleAdvance,
        handleGoBack,
        handleSelectPost,
        paused,
        togglePause,
        progress: finished ? 0 : progress,
        caughtUp: finished && !hasNext,
        markReady: setReadyForPostId,
        // Neither of these is ever reset, so this stays true for good once the
        // first post has loaded. Media posts and threads never report being
        // ready, so without reachedEnd the overlay could cover the last post
        // forever.
        initialLoadComplete: readyForPostId !== null || reachedEnd,
    };
}
