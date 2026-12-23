import { router } from '@inertiajs/react';
import axios from 'axios';
import {
    useCallback,
    useEffect,
    useMemo,
    useReducer,
    useRef,
    useState,
} from 'react';
import { dedupeAgainstHistory } from '@/lib/feedDedup';
import type { FeedResponse, Post } from '@/types/post';
import type { ContentBehavior } from '@/types/preferences';

const REFILL_THRESHOLD = 5;
const HISTORY_CAP = 50;
// Bounds retries for an account whose fetch keeps erroring — without this, a
// persistently-failing account (not just a one-off blip) would retry forever
// on every refill tick, since a failed fetch's cursor deliberately isn't
// treated as "exhausted" (see the enqueue reducer case below).
const MAX_ACCOUNT_RETRIES = 3;
// Wait before retrying after the 1st and 2nd consecutive failure. With an
// empty queue the refill effect re-fires as soon as a failure lands, so
// without a pause all the retries would be spent within a brief outage.
const RETRY_DELAYS_MS = [1000, 5000];

function wait(ms: number): Promise<void> {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

type AccountCursors = Record<number, string | null>;

// Raw per-account outcome of a fetch, before the reducer decides whether it
// should be retried, given up on, or recorded as a successful page.
type AccountResult = {
    accountId: number;
    posts: Post[];
    nextCursor: string | null;
    failed: boolean;
};

type State = {
    path: Post[];
    position: number;
    // Per-account pagination cursor — null means that account is exhausted
    // (no more pages, or it kept failing past MAX_ACCOUNT_RETRIES). An
    // account absent from this map hasn't been fetched yet (only true
    // before the very first batch arrives).
    cursors: AccountCursors;
    // Consecutive fetch failures per account, since the last success. Reset
    // to 0 on success; once it hits MAX_ACCOUNT_RETRIES the account's cursor
    // is set to null so it stops being retried.
    failureCounts: Record<number, number>;
    // Whether the account's most recent fetch attempt errored. Cleared back
    // to false the next time that account fetches successfully. Distinct
    // from failureCounts reaching the retry cap — this just reflects "last
    // attempt didn't work", for UI display.
    failed: Record<number, boolean>;
};
type Action =
    | { type: 'advance' }
    | { type: 'go_back' }
    | { type: 'skip_to'; postId: string }
    | {
          type: 'enqueue';
          posts: Post[];
          results: AccountResult[];
          bufferSize: number;
          // Initial load streams one dispatch per account as each resolves
          // (see the effect below) rather than waiting for all of them —
          // sortedMerge interleaves each arrival into the queue by
          // created_at so that streaming doesn't put an account's older
          // first page ahead of another account's newer one. Refills
          // (fetchMore) always append instead: once something is queued,
          // a later page shouldn't reorder it out from under the user.
          sortedMerge: boolean;
      };

// `incoming` is sorted newest-first, but `existing` (the current queue)
// isn't guaranteed to be — skipTo() deliberately reorders it, and an
// append-only refill (fetchMore) can land in between two streamed initial-
// load dispatches. So rather than a two-pointer merge that assumes both
// sides are globally sorted (and would silently misorder anything after
// the first out-of-order item), each incoming post is inserted just before
// the first existing post it's newer than or equal to — leaving every
// other existing post, and any prior reordering, untouched.
function mergeSortedByDate(existing: Post[], incoming: Post[]): Post[] {
    const result = [...existing];

    for (const post of incoming) {
        const insertAt = result.findIndex(
            (p) => p.created_at.localeCompare(post.created_at) <= 0,
        );

        if (insertAt === -1) {
            result.push(post);
        } else {
            result.splice(insertAt, 0, post);
        }
    }

    return result;
}

function reducer(state: State, action: Action): State {
    switch (action.type) {
        case 'advance': {
            if (state.position >= state.path.length) {
                return state;
            }

            let position = state.position + 1;
            let path = state.path;

            if (position > HISTORY_CAP) {
                const excess = position - HISTORY_CAP;
                path = path.slice(excess);
                position -= excess;
            }

            return { ...state, path, position };
        }

        case 'go_back': {
            if (state.position === 0) {
                return state;
            }

            return { ...state, position: state.position - 1 };
        }

        // Reorders the queue so the target post is immediately next in line
        // (skipping past whatever was ahead of it) without dropping any
        // posts — the caller then advance()s into it for the transition.
        // Only searches the queue, not history: the current post can't
        // target itself, and re-queuing a past post would resurrect it.
        case 'skip_to': {
            const targetIndex = state.path.findIndex(
                (post, index) =>
                    index > state.position && post.id === action.postId,
            );

            if (targetIndex === -1) {
                return state;
            }

            const path = [...state.path];
            const [target] = path.splice(targetIndex, 1);
            path.splice(state.position + 1, 0, target);

            return { ...state, path };
        }

        case 'enqueue': {
            const currentPost = state.path[state.position] ?? null;
            const queuePosts = state.path.slice(state.position + 1);
            const historyPart = state.path.slice(0, state.position);

            // Dedup against the whole path (history + current + queue), not
            // just this batch — accounts resolve one at a time now, so a
            // duplicate can arrive in a later dispatch than the post it
            // duplicates. Uncapped here: bufferSize is enforced on the
            // merged queue below instead of per streamed batch, since a
            // single account's batch is far smaller than bufferSize and
            // would make the cap inert if applied per-dispatch.
            const incoming = dedupeAgainstHistory(
                action.posts,
                state.path,
                Number.POSITIVE_INFINITY,
            );
            const merged = (
                action.sortedMerge
                    ? mergeSortedByDate(queuePosts, incoming)
                    : [...queuePosts, ...incoming]
            ).slice(0, action.bufferSize);
            const cursors = { ...state.cursors };
            const failureCounts = { ...state.failureCounts };
            const failed = { ...state.failed };

            for (const result of action.results) {
                if (result.failed) {
                    const count = (failureCounts[result.accountId] ?? 0) + 1;
                    failureCounts[result.accountId] = count;
                    failed[result.accountId] = true;
                    cursors[result.accountId] =
                        count >= MAX_ACCOUNT_RETRIES
                            ? null
                            : (result.nextCursor ?? '');
                } else {
                    failureCounts[result.accountId] = 0;
                    failed[result.accountId] = false;
                    cursors[result.accountId] = result.nextCursor;
                }
            }

            const withAccountState = {
                ...state,
                cursors,
                failureCounts,
                failed,
            };

            if (currentPost === null) {
                if (merged.length === 0) {
                    return withAccountState;
                }

                return {
                    ...withAccountState,
                    path: [...historyPart, ...merged],
                    position: historyPart.length,
                };
            }

            return {
                ...withAccountState,
                path: [...historyPart, currentPost, ...merged],
            };
        }
    }
}

function shouldSkipPost(
    post: Post,
    cwBehavior: ContentBehavior,
    sensitiveMediaBehavior: ContentBehavior,
): boolean {
    if (post.cw_text !== null && cwBehavior === 'skip') {
        return true;
    }

    if (post.sensitive_media && sensitiveMediaBehavior === 'skip') {
        return true;
    }

    return false;
}

export function useFeedQueue({
    accounts,
    cwBehavior = 'blur' as ContentBehavior,
    sensitiveMediaBehavior = 'blur' as ContentBehavior,
    // Mirrors config/feed.php's buffer_size default; callers with access to
    // that config (see feed.tsx) should pass it through so the client-side
    // memory ceiling stays in sync with the server's.
    bufferSize = 200,
}: {
    accounts: { id: number }[];
    cwBehavior?: ContentBehavior;
    sensitiveMediaBehavior?: ContentBehavior;
    bufferSize?: number;
}) {
    'use no memo';

    const filterPost = useCallback(
        (post: Post) =>
            !shouldSkipPost(post, cwBehavior, sensitiveMediaBehavior),
        [cwBehavior, sensitiveMediaBehavior],
    );

    const [state, dispatch] = useReducer(reducer, {
        path: [],
        position: 0,
        cursors: {},
        failureCounts: {},
        failed: {},
    });

    const current = state.path[state.position] ?? null;
    const queue = useMemo(
        () => state.path.slice(state.position + 1),
        [state.path, state.position],
    );

    const [loadedAccounts, setLoadedAccounts] = useState(0);
    const totalAccounts = accounts.length;

    const fetchAccount = useCallback(
        async (
            accountId: number,
            cursor: string | null,
        ): Promise<AccountResult> => {
            try {
                const { data } = await axios.get<FeedResponse>(
                    `/feed/accounts/${accountId}`,
                    {
                        params: cursor ? { cursor } : undefined,
                        headers: { Accept: 'application/json' },
                    },
                );

                return {
                    accountId,
                    posts: data.posts,
                    nextCursor: data.next_cursor,
                    failed: false,
                };
            } catch (error) {
                const status = axios.isAxiosError(error)
                    ? error.response?.status
                    : undefined;

                if (status === 401 || status === 419) {
                    router.visit('/login');
                } else {
                    console.error(
                        '[useFeedQueue] Failed to fetch account',
                        accountId,
                        error,
                    );
                }

                // Echo back the cursor that was attempted — the reducer
                // decides whether to retry it or give up, since only it
                // knows this account's recent failure history.
                return {
                    accountId,
                    posts: [],
                    nextCursor: cursor,
                    failed: true,
                };
            }
        },
        [],
    );

    // The last page attempt made for each account, as cursor plus failure
    // count. Every outcome changes one or the other, so comparing against it
    // stops a refill repeating an attempt that's in flight or already done.
    const attemptsRef = useRef<Record<number, string>>({});

    // Each account refills independently and is queued as it resolves, so one
    // that's slow, or pausing before a retry, doesn't hold up the others.
    const fetchMore = useCallback(
        (cursors: AccountCursors, failureCounts: Record<number, number>) => {
            for (const [id, cursor] of Object.entries(cursors)) {
                const accountId = Number(id);
                const failures = failureCounts[accountId] ?? 0;
                const attempt = `${failures}:${cursor}`;

                if (
                    cursor === null ||
                    attemptsRef.current[accountId] === attempt
                ) {
                    continue;
                }

                attemptsRef.current[accountId] = attempt;

                const pause =
                    failures > 0
                        ? wait(RETRY_DELAYS_MS[failures - 1] ?? 0)
                        : Promise.resolve();

                pause
                    .then(() => fetchAccount(accountId, cursor))
                    .then((result) => {
                        // Append, not sortedMerge: once something's queued, a
                        // refill page shouldn't reorder it out from under the
                        // user even if the new page happens to skew newer.
                        dispatch({
                            type: 'enqueue',
                            posts: result.posts.filter(filterPost),
                            results: [result],
                            bufferSize,
                            sortedMerge: false,
                        });
                    });
            }
        },
        [fetchAccount, filterPost, bufferSize],
    );

    // Initial load: fan out one request per connected account and dispatch
    // each as it resolves, instead of waiting on every account before
    // showing anything — the point is to not let one slow account hold up
    // first paint. sortedMerge interleaves each arrival by created_at so a
    // slower account's result still lands in the right chronological spot.
    // loadedAccounts/totalAccounts let the UI show real progress meanwhile.
    useEffect(() => {
        if (accounts.length === 0) {
            return;
        }

        let cancelled = false;

        for (const account of accounts) {
            fetchAccount(account.id, null).then((result) => {
                if (cancelled) {
                    return;
                }

                setLoadedAccounts((n) => n + 1);

                const posts = result.posts.filter(filterPost);
                dispatch({
                    type: 'enqueue',
                    posts,
                    results: [result],
                    bufferSize,
                    sortedMerge: true,
                });
            });
        }

        return () => {
            cancelled = true;
        };
        // fetchAccount/filterPost are deliberately omitted: including them
        // would also re-run this effect (and refetch everything) whenever
        // cwBehavior/sensitiveMediaBehavior change, which should only
        // re-filter already-loaded posts, not restart the fetch.
        // eslint-disable-next-line react-hooks/exhaustive-deps, @eslint-react/exhaustive-deps
    }, [accounts]);

    useEffect(() => {
        if (queue.length <= REFILL_THRESHOLD) {
            fetchMore(state.cursors, state.failureCounts);
        }
    }, [queue.length, state.cursors, state.failureCounts, fetchMore]);

    const advance = useCallback(() => {
        dispatch({ type: 'advance' });
    }, []);

    const goBack = useCallback(() => {
        dispatch({ type: 'go_back' });
    }, []);

    const skipTo = useCallback((postId: string) => {
        dispatch({ type: 'skip_to', postId });
    }, []);

    const failedAccounts = useMemo(
        () => Object.values(state.failed).filter(Boolean).length,
        [state.failed],
    );

    return {
        current,
        queue,
        advance,
        goBack,
        skipTo,
        canGoBack: state.position > 0,
        loadedAccounts,
        totalAccounts,
        failedAccounts,
    };
}
