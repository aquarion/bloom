import { expect, it } from 'vitest';
import { makePost } from '@/test/make-post';
import type { Post } from '@/types/post';
import {
    createSequentialState,
    sequentialReducer,
    timelineTime,
} from './sequentialQueue';
import type { SequentialAction, SequentialState } from './sequentialQueue';

const at = (minute: number) =>
    `2026-06-01T12:${String(minute).padStart(2, '0')}:00Z`;
const post = (id: string, minute: number, rest: Partial<Post> = {}) =>
    makePost({ id, created_at: at(minute), ...rest });
const page = (
    accountId: number,
    posts: Post[],
    rest: { failed?: boolean; limit?: number } = {},
): SequentialAction => ({
    type: 'page',
    accountId,
    posts,
    failed: false,
    limit: 200,
    ...rest,
});
const run = (state: SequentialState, ...actions: SequentialAction[]) =>
    actions.reduce(sequentialReducer, state);
const ids = (state: SequentialState) => state.path.map((p) => p.id);
const advance: SequentialAction = { type: 'advance' };

it('interleaves first pages oldest first', () => {
    const state = run(
        createSequentialState(2),
        page(1, [post('d', 4), post('b', 2)]),
        page(2, [post('c', 3), post('a', 1)]),
    );
    expect(ids(state)).toEqual(['a', 'b', 'c', 'd']);
    expect(state.started).toBe(true);
});

it('dates a boost by when it was boosted', () => {
    const boost = post('boost', 0, {
        created_at: '2023-01-01T00:00:00Z',
        boosted_by: 'Sam',
        boosted_by_created_at: at(5),
    });
    const state = run(createSequentialState(1), page(1, [boost, post('a', 1)]));
    expect(ids(state)).toEqual(['a', 'boost']);
});

it('compares instants, not date strings', () => {
    const later = post('later', 0, { created_at: '2026-06-01T11:30:00-01:00' });
    const state = run(createSequentialState(1), page(1, [later, post('a', 5)]));
    expect(ids(state)).toEqual(['a', 'later']);
});

it('sorts an unreadable date first', () => {
    expect(timelineTime(post('x', 0, { created_at: 'nope' }))).toBe(0);
});

it('waits for every account, or for the deadline with something to play', () => {
    const one = run(createSequentialState(2), page(1, [post('a', 1)]));
    expect(one.started).toBe(false);
    expect(run(one, { type: 'start_deadline' }).started).toBe(true);

    const none = run(createSequentialState(2), { type: 'start_deadline' });
    expect(none.started).toBe(false);
    expect(run(none, page(1, [post('a', 1)])).started).toBe(true);
});

it('counts a failed account as settled, then merges its first page by date', () => {
    const state = run(
        createSequentialState(2),
        page(1, [post('b', 2), post('d', 4)]),
        page(2, [], { failed: true }),
    );
    expect(state.started).toBe(true);
    expect([...state.failed]).toEqual([2]);

    const recovered = run(state, page(2, [post('a', 1), post('c', 3)]));
    expect(ids(recovered)).toEqual(['b', 'a', 'c', 'd']); // 'b' is on screen
    expect(recovered.failed.size).toBe(0);
});

it('appends later pages even when a post is older than the queue', () => {
    const state = run(
        createSequentialState(1),
        page(1, [post('b', 2), post('d', 4)]),
        page(1, [post('e', 5), post('c', 3), post('d', 4), post('b', 2)]),
    );
    expect(ids(state)).toEqual(['b', 'd', 'c', 'e']);
});

it('never replays a post that has dropped out of the 50-post history', () => {
    const first = Array.from({ length: 59 }, (_, i) => post(`p${i}`, i));
    let state = run(createSequentialState(1), page(1, first));
    state = run(state, ...first.map(() => advance));
    expect(ids(state)).not.toContain('p0');

    state = run(state, page(1, first));
    expect(state.path[state.position]).toBeUndefined();
});

it('resumes when a post arrives after the end', () => {
    const state = run(
        createSequentialState(1),
        page(1, [post('a', 1)]),
        advance,
        page(1, [post('b', 2), post('a', 1)]),
    );
    expect(state.path[state.position].id).toBe('b');
});

it('plays posts folded into a thread after its head has been seen', () => {
    const head = post('head', 1);
    const reply = post('reply', 2, {
        author_handle: '@other@example.com',
        in_timeline: true,
    });
    const more = post('more', 3, { in_timeline: true });
    const thread = [head, reply, more];
    const state = run(
        createSequentialState(1),
        page(1, [head]),
        page(1, [{ ...head, thread }]),
        page(1, [{ ...head, thread }]),
    );
    expect(ids(state)).toEqual(['head', 'reply', 'more']);
});

it('leaves out thread posts that were never in the timeline', () => {
    const head = post('head', 1);
    const state = run(
        createSequentialState(1),
        page(1, [head]),
        page(1, [{ ...head, thread: [head, post('stranger', 2)] }]),
    );
    expect(ids(state)).toEqual(['head']);
});

it('plays posts folded into a boost that has been seen', () => {
    const head = post('head', 1, { boosted_by: 'Sam' });
    const more = post('more', 3, { in_timeline: true });
    const state = run(
        createSequentialState(1),
        page(1, [head]),
        page(1, [{ ...head, thread: [head, more] }]),
    );
    expect(ids(state)).toEqual(['head', 'more']);
});

it('offers posts again later if the queue was full', () => {
    const newer = [post('c', 3), post('d', 4)];
    let state = run(
        createSequentialState(1),
        page(1, [post('a', 1), post('b', 2)], { limit: 2 }),
        page(1, newer, { limit: 2 }),
    );
    expect(ids(state)).toEqual(['a', 'b', 'c']); // 'a' is on screen, two queued

    state = run(state, advance, page(1, newer, { limit: 2 }));
    expect(ids(state)).toEqual(['a', 'b', 'c', 'd']);
});

it('forgets a queued post that a late first page pushes out', () => {
    let state = run(
        createSequentialState(2),
        page(1, [post('b', 2), post('c', 3), post('d', 4)], { limit: 3 }),
        { type: 'start_deadline' },
        page(2, [post('a', 1)], { limit: 2 }),
    );
    expect(ids(state)).toEqual(['b', 'a', 'c']);

    state = run(state, advance, page(1, [post('d', 4)], { limit: 2 }));
    expect(ids(state)).toEqual(['b', 'a', 'c', 'd']);
});

it('carries on from a post that was skipped to', () => {
    const state = run(
        createSequentialState(1),
        page(1, [post('a', 1), post('b', 2), post('c', 3), post('d', 4)]),
        { type: 'skip_to', postId: 'c' },
        advance,
        page(1, [post('e', 5), post('d', 4), post('c', 3), post('b', 2)]),
    );
    expect(ids(state).slice(state.position)).toEqual(['c', 'd', 'e']);
});
