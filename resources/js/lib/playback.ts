import type { Post } from '@/types/post';

const HISTORY_CAP = 50;

// Posts before `position` are history, the one at it is on screen, and the
// rest are queued. `position` is path.length once everything has played.
export type Playback = { path: Post[]; position: number };

export function advancePlayback<S extends Playback>(state: S): S {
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

export function goBackPlayback<S extends Playback>(state: S): S {
    if (state.position === 0) {
        return state;
    }

    return { ...state, position: state.position - 1 };
}

// Makes the target post next in line, so that playback carries on from it. The
// posts before it go into history behind the current one: going back from the
// target returns to where the viewer was, then to what they skipped. The caller
// then advance()s into the target for the transition. Only searches the queue,
// not history: the current post can't target itself, and re-queuing a past post
// would resurrect it.
export function skipToInPlayback<S extends Playback>(
    state: S,
    postId: string,
): S {
    const targetIndex = state.path.findIndex(
        (post, index) => index > state.position && post.id === postId,
    );

    if (targetIndex === -1) {
        return state;
    }

    const path = [
        ...state.path.slice(0, state.position),
        ...state.path.slice(state.position + 1, targetIndex),
        state.path[state.position],
        ...state.path.slice(targetIndex),
    ];

    return { ...state, path, position: targetIndex - 1 };
}
