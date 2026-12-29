import { dedupeAgainstHistory, postKey } from '@/lib/feedDedup';
import {
    advancePlayback,
    goBackPlayback,
    skipToInPlayback,
} from '@/lib/playback';
import type { Playback } from '@/lib/playback';
import type { Post } from '@/types/post';

export type SequentialState = Playback & {
    // Nothing is shown until this is true, so that accounts which answer at
    // different speeds can still be put in date order. Never goes back.
    started: boolean;
    deadlinePassed: boolean;
    totalAccounts: number;
    // Keys of posts that must not be queued again. Kept apart from `path`,
    // whose history is capped, because every poll returns posts that have
    // already played.
    seen: ReadonlySet<string>;
    // Accounts that have answered at all, even with a failure.
    settled: ReadonlySet<number>;
    // Accounts whose first page has been merged.
    loaded: ReadonlySet<number>;
    // Accounts whose latest request failed.
    failed: ReadonlySet<number>;
};

type PageAction = {
    type: 'page';
    accountId: number;
    posts: Post[];
    failed: boolean;
    // The most posts that can be waiting to play.
    limit: number;
};

export type SequentialAction =
    | PageAction
    | { type: 'start_deadline' }
    | { type: 'advance' }
    | { type: 'go_back' }
    | { type: 'skip_to'; postId: string };

export function createSequentialState(totalAccounts: number): SequentialState {
    return {
        path: [],
        position: 0,
        started: false,
        deadlinePassed: false,
        totalAccounts,
        seen: new Set(),
        settled: new Set(),
        loaded: new Set(),
        failed: new Set(),
    };
}

/**
 * When a post reached the timeline: for a boost, when it was boosted. Parsed
 * because providers don't agree on a date format. An unreadable date is 0.
 */
export function timelineTime(post: Post): number {
    const time = Date.parse(post.boosted_by_created_at ?? post.created_at);

    return Number.isNaN(time) ? 0 : time;
}

function oldestFirst(posts: Post[]): Post[] {
    return posts.toSorted((a, b) => timelineTime(a) - timelineTime(b));
}

/** The keys of a post and everything that plays as part of its thread. */
function keysOf(post: Post): string[] {
    return [postKey(post), ...(post.thread ?? []).map(postKey)];
}

/**
 * Drops posts that have been queued before. If the author has since added to a
 * thread, the server folds the additions into the first post, so they're taken
 * back out to play by themselves. Other people's replies aren't, nor is anything
 * from a boost, because those wouldn't be in the timeline in their own right.
 */
function unseenPosts(posts: Post[], seen: ReadonlySet<string>): Post[] {
    return posts.flatMap((post) => {
        if (!seen.has(postKey(post))) {
            return [post];
        }

        if (post.boosted_by !== null) {
            return [];
        }

        return (post.thread ?? [])
            .slice(1)
            .filter(
                (entry) =>
                    entry.author_handle === post.author_handle &&
                    !seen.has(postKey(entry)),
            );
    });
}

// Leaves the existing order alone, since skipTo() may have changed it.
function mergeByDate(queue: Post[], incoming: Post[]): Post[] {
    const result = [...queue];

    for (const post of incoming) {
        const index = result.findIndex(
            (queued) => timelineTime(queued) > timelineTime(post),
        );

        result.splice(index === -1 ? result.length : index, 0, post);
    }

    return result;
}

function receivePage(state: SequentialState, action: PageAction) {
    const { accountId, limit } = action;
    const settled = new Set(state.settled).add(accountId);
    const failed = new Set(state.failed);

    if (action.failed) {
        return { ...state, settled, failed: failed.add(accountId) };
    }

    failed.delete(accountId);

    const offered = unseenPosts(action.posts, state.seen);
    const incoming = oldestFirst(
        dedupeAgainstHistory(offered, state.path, Number.POSITIVE_INFINITY),
    );

    const firstUnplayed = state.started ? state.position + 1 : 0;
    const played = state.path.slice(0, firstUnplayed);
    const unplayed = state.path.slice(firstUnplayed);
    const queue = state.loaded.has(accountId)
        ? [...unplayed, ...incoming]
        : mergeByDate(unplayed, incoming);

    const seen = new Set([...state.seen, ...offered.flatMap(keysOf)]);

    // Posts there's no room for can be queued by a later poll instead.
    for (const key of queue.slice(limit).flatMap(keysOf)) {
        seen.delete(key);
    }

    return {
        ...state,
        path: [...played, ...queue.slice(0, limit)],
        seen,
        settled,
        loaded: new Set(state.loaded).add(accountId),
        failed,
    };
}

function startIfReady(state: SequentialState): SequentialState {
    const ready =
        state.settled.size >= state.totalAccounts ||
        (state.deadlinePassed && state.path.length > 0);

    return ready && !state.started ? { ...state, started: true } : state;
}

export function sequentialReducer(
    state: SequentialState,
    action: SequentialAction,
): SequentialState {
    switch (action.type) {
        case 'page':
            return startIfReady(receivePage(state, action));

        case 'start_deadline':
            return startIfReady({ ...state, deadlinePassed: true });

        case 'advance':
            return advancePlayback(state);

        case 'go_back':
            return goBackPlayback(state);

        case 'skip_to':
            return skipToInPlayback(state, action.postId);
    }
}
