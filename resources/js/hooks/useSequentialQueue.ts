import {
    useCallback,
    useEffect,
    useEffectEvent,
    useMemo,
    useReducer,
} from 'react';
import type { FeedQueue } from '@/hooks/useFeedQueue';
import { fetchAccountPage } from '@/lib/fetchAccountPage';
import {
    createSequentialState,
    sequentialReducer,
} from '@/lib/sequentialQueue';
import { shouldSkipPost } from '@/lib/shouldSkipPost';
import { wait } from '@/lib/wait';
import type { Post } from '@/types/post';
import type { ContentBehavior } from '@/types/preferences';

const POLL_INTERVAL_MS = 60_000;
// How long to wait for slow accounts before playing what has arrived.
const START_DEADLINE_MS = 10_000;
// Longer than the server's own 30-second limit, so this only ends requests
// that have been lost, such as when a laptop sleeps. Without it, a lost
// request would stop its account from being polled again.
const REQUEST_TIMEOUT_MS = 45_000;
// Waits before retrying a failed first load. After that, polling retries it.
const FIRST_LOAD_RETRY_DELAYS_MS = [1_000, 5_000];

/**
 * Plays the latest page from every account oldest first, then polls for new
 * posts and adds them to the end. A drop-in alternative to useFeedQueue.
 */
export function useSequentialQueue({
    accounts,
    cwBehavior = 'blur',
    sensitiveMediaBehavior = 'blur',
    bufferSize = 200,
}: {
    accounts: { id: number }[];
    cwBehavior?: ContentBehavior;
    sensitiveMediaBehavior?: ContentBehavior;
    bufferSize?: number;
}): FeedQueue {
    const [state, dispatch] = useReducer(
        sequentialReducer,
        accounts.length,
        createSequentialState,
    );

    const receive = useEffectEvent(
        (accountId: number, posts: Post[], failed: boolean) => {
            const isSkipped = (post: Post) =>
                shouldSkipPost(post, cwBehavior, sensitiveMediaBehavior);

            dispatch({
                type: 'page',
                accountId,
                posts: posts
                    .filter((post) => !isSkipped(post))
                    .map((post) => ({
                        ...post,
                        // Skipped replies mustn't be taken out of a thread
                        // to play by themselves.
                        thread: post.thread?.map((entry) =>
                            isSkipped(entry)
                                ? { ...entry, in_timeline: false }
                                : entry,
                        ),
                    })),
                failed,
                limit: bufferSize,
            });
        },
    );

    useEffect(() => {
        // Local rather than refs: strict mode mounts twice, and the second
        // mount mustn't wait for requests that the first one abandoned.
        const busy = new Set<number>();
        const gone = new Set<number>();
        let cancelled = false;

        const load = async (accountId: number, retryDelays: number[]) => {
            busy.add(accountId);

            const page = await fetchAccountPage(accountId, null, {
                timeout: REQUEST_TIMEOUT_MS,
            });

            if (cancelled) {
                return;
            }

            if (page.gone) {
                gone.add(accountId);
            }

            receive(accountId, page.posts, page.failed && !page.gone);

            const [delay, ...laterDelays] = retryDelays;

            // Still counts as busy, so that a poll can't overlap the retry.
            if (page.failed && !page.gone && delay !== undefined) {
                await wait(delay);

                if (!cancelled) {
                    await load(accountId, laterDelays);
                }

                return;
            }

            busy.delete(accountId);
        };

        for (const { id } of accounts) {
            void load(id, FIRST_LOAD_RETRY_DELAYS_MS);
        }

        const poll = setInterval(() => {
            for (const { id } of accounts) {
                if (!busy.has(id) && !gone.has(id)) {
                    void load(id, []);
                }
            }
        }, POLL_INTERVAL_MS);
        const deadline = setTimeout(
            () => dispatch({ type: 'start_deadline' }),
            START_DEADLINE_MS,
        );

        return () => {
            cancelled = true;
            clearInterval(poll);
            clearTimeout(deadline);
        };
    }, [accounts]);

    const queue = useMemo(
        () => (state.started ? state.path.slice(state.position + 1) : []),
        [state.started, state.path, state.position],
    );

    const advance = useCallback(() => dispatch({ type: 'advance' }), []);
    const goBack = useCallback(() => dispatch({ type: 'go_back' }), []);
    const skipTo = useCallback(
        (postId: string) => dispatch({ type: 'skip_to', postId }),
        [],
    );

    return {
        current: state.started ? (state.path[state.position] ?? null) : null,
        queue,
        advance,
        goBack,
        skipTo,
        canGoBack: state.position > 0,
        loadedAccounts: state.settled.size,
        totalAccounts: accounts.length,
        failedAccounts: state.failed.size,
    };
}
