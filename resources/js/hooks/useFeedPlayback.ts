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
    // Whether running out of posts is the normal end of the queue, to be shown
    // as being up to date. Otherwise the feed loops, and running out only means
    // that the posts to go back to haven't arrived yet.
    waitsForPosts: boolean;
    reduceMotion: boolean;
}) {
    const { current, queue, advance, goBack, skipTo, canGoBack } = feedQueue;
    const [paused, setPaused] = useState(false);
    const [readyForPostId, setReadyForPostId] = useState<string | null>(null);
    const [finished, setFinished] = useState(false);
    // Never reset, so the loading overlay stays away for good.
    const [initialLoadComplete, setInitialLoadComplete] = useState(false);
    const hasNext = queue.length > 0;

    const { handleAdvance, resetCarouselProgress, ...transition } =
        useFeedTransition({
            current,
            queue,
            advance: () => {
                advance();
                setFinished(false);
                // In case the first post never got as far as showing.
                setInitialLoadComplete(true);
            },
            // Either way, the last post stays up until another arrives.
            onEnd: () => {
                setFinished(true);
                setInitialLoadComplete(true);

                if (!waitsForPosts) {
                    // Tells the queue to try going back to the beginning.
                    advance();
                }
            },
            // Posts now always arrive asynchronously (one fetch per account),
            // so there's never a synchronously-available post to seed
            // nextBackground with here — the page falls back to `current` until
            // the first transition's onComplete populates it for real.
            initialPosts: [],
            reduceMotion,
        });

    // A feed that loops keeps its timer going at the end, to try again.
    const canMoveOn = finished
        ? hasNext || !waitsForPosts
        : readyForPostId === current?.id;

    const { progress } = useAutoAdvance({
        duration: finished && hasNext ? ARRIVAL_DELAY_MS : POST_DURATION_MS,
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
        caughtUp: waitsForPosts && finished && !hasNext,
        markReady: setReadyForPostId,
        markShown: () => setInitialLoadComplete(true),
        initialLoadComplete,
    };
}
