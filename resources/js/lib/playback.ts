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

// Reorders the queue so the target post is immediately next in line
// (skipping past whatever was ahead of it) without dropping any
// posts — the caller then advance()s into it for the transition.
// Only searches the queue, not history: the current post can't
// target itself, and re-queuing a past post would resurrect it.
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

    const path = [...state.path];
    const [target] = path.splice(targetIndex, 1);
    path.splice(state.position + 1, 0, target);

    return { ...state, path };
}
