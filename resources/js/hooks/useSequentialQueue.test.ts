import { act, renderHook } from '@testing-library/react';
import axios from 'axios';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { makePost } from '@/test/make-post';
import type { Post } from '@/types/post';
import { useSequentialQueue } from './useSequentialQueue';

vi.mock('axios');
vi.mock('@inertiajs/react', () => ({
    router: {
        visit: vi.fn(),
    },
}));

type Response = { data: { posts: Post[]; next_cursor: string | null } };

const oneAccount = [{ id: 1 }];
const twoAccounts = [{ id: 1 }, { id: 2 }];
const a = makePost({ id: 'a', created_at: '2026-06-01T12:01:00Z' });
const b = makePost({ id: 'b', created_at: '2026-06-01T12:02:00Z' });

let responders: Record<string, () => Promise<Response>> = {};

function respond(accountId: number, responder: () => Promise<Response>) {
    responders[`/feed/accounts/${accountId}`] = responder;
}

const page = (posts: Post[], next_cursor: string | null = null) =>
    Promise.resolve({ data: { posts, next_cursor } });

const tick = (ms: number) => act(() => vi.advanceTimersByTimeAsync(ms));

beforeEach(() => {
    vi.useFakeTimers();
    vi.spyOn(console, 'error').mockImplementation(() => {});
    responders = {};
    vi.mocked(axios.isAxiosError).mockReset();
    vi.mocked(axios.get)
        .mockReset()
        .mockImplementation(((url: string) => responders[url]()) as never);
});

afterEach(() => {
    vi.useRealTimers();
});

it('polls every account each minute without a cursor and appends new posts', async () => {
    let posts = [a];
    respond(1, () => page(posts, 'older'));

    const { result } = renderHook(() =>
        useSequentialQueue({ accounts: oneAccount }),
    );
    await tick(0);
    expect(result.current.current?.id).toBe('a');
    expect(axios.get).toHaveBeenCalledTimes(1); // never pages back

    posts = [b, a];
    await tick(60_000);
    expect(result.current.queue.map((p) => p.id)).toEqual(['b']);
    expect(axios.get).toHaveBeenLastCalledWith('/feed/accounts/1', {
        params: undefined,
        headers: { Accept: 'application/json' },
        timeout: 45_000,
    });
});

it('starts without a slow account after 10 seconds', async () => {
    respond(1, () => page([a]));
    respond(2, () => new Promise(() => {}));

    const { result } = renderHook(() =>
        useSequentialQueue({ accounts: twoAccounts }),
    );
    await tick(9_999);
    expect(result.current.current).toBeNull();
    expect(result.current.queue).toEqual([]);
    expect(result.current.loadedAccounts).toBe(1);

    await tick(1);
    expect(result.current.current?.id).toBe('a');
});

it('retries a failed first load after 1 and 5 seconds, then on each poll', async () => {
    respond(1, () => Promise.reject(new Error('down')));

    const { result } = renderHook(() =>
        useSequentialQueue({ accounts: oneAccount }),
    );
    await tick(0);
    expect(axios.get).toHaveBeenCalledTimes(1);
    expect(result.current.failedAccounts).toBe(1);

    await tick(1_000);
    expect(axios.get).toHaveBeenCalledTimes(2);
    await tick(5_000);
    expect(axios.get).toHaveBeenCalledTimes(3);
    await tick(53_000);
    expect(axios.get).toHaveBeenCalledTimes(3);

    respond(1, () => page([a]));
    await tick(1_000);
    expect(axios.get).toHaveBeenCalledTimes(4);
    expect(result.current.failedAccounts).toBe(0);
    expect(result.current.current?.id).toBe('a');
});

it('does not start a second request while one is in flight', async () => {
    respond(1, () => new Promise(() => {}));

    renderHook(() => useSequentialQueue({ accounts: oneAccount }));
    await tick(180_000);

    expect(axios.get).toHaveBeenCalledTimes(1);
});

it('stops polling an account that is gone', async () => {
    vi.mocked(axios.isAxiosError).mockReturnValue(true);
    respond(1, () => Promise.reject({ response: { status: 404 } }));

    const { result } = renderHook(() =>
        useSequentialQueue({ accounts: oneAccount }),
    );
    await tick(180_000);

    expect(axios.get).toHaveBeenCalledTimes(1);
    expect(result.current.failedAccounts).toBe(0);
    expect(result.current.loadedAccounts).toBe(1);
});

it('stops polling when unmounted', async () => {
    respond(1, () => page([a]));

    const { unmount } = renderHook(() =>
        useSequentialQueue({ accounts: oneAccount }),
    );
    await tick(0);
    unmount();
    await tick(180_000);

    expect(axios.get).toHaveBeenCalledTimes(1);
});

it('stops retrying a failed first load when unmounted', async () => {
    respond(1, () => Promise.reject(new Error('down')));

    const { unmount } = renderHook(() =>
        useSequentialQueue({ accounts: oneAccount }),
    );
    await tick(0);
    unmount();
    await tick(180_000);

    expect(axios.get).toHaveBeenCalledTimes(1);
});

it('applies the skip preference to polled posts', async () => {
    let posts = [a];
    respond(1, () => page(posts));

    const { result } = renderHook(() =>
        useSequentialQueue({ accounts: oneAccount, cwBehavior: 'skip' }),
    );
    await tick(0);

    posts = [makePost({ id: 'hidden', cw_text: 'x' }), b, a];
    await tick(60_000);

    expect(result.current.queue.map((p) => p.id)).toEqual(['b']);
});

it('applies the skip preference to posts folded into a thread', async () => {
    let posts = [a];
    respond(1, () => page(posts));

    const { result } = renderHook(() =>
        useSequentialQueue({
            accounts: oneAccount,
            sensitiveMediaBehavior: 'skip',
        }),
    );
    await tick(0);

    const hidden = makePost({
        id: 'hidden',
        sensitive_media: true,
        in_timeline: true,
    });
    posts = [{ ...a, thread: [a, hidden, { ...b, in_timeline: true }] }];
    await tick(60_000);

    expect(result.current.queue.map((p) => p.id)).toEqual(['b']);
});
