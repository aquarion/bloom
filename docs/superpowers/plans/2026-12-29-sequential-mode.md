# Sequential Mode Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a second feed mode that plays the latest page from every account oldest first, then stays live, adding new posts to the end and waiting when it runs out.

**Architecture:** `/feed/sequential` renders the existing `feed` page with `mode: 'sequential'`. The page picks one of two queue hooks and hands the result to the same `FeedView`. A new `useSequentialQueue` hook does the loading and polling, and a pure reducer in `lib/sequentialQueue.ts` does the ordering and de-duplication. No provider or database changes. The aggregator only gains an `in_timeline` mark on posts it folds into a thread.

**Tech Stack:** Laravel 13, Inertia 3, React 19, TypeScript, Wayfinder, axios, Vitest 5, Pest 4 (with browser tests)

**Spec:** [Ticket 581](https://github.com/aquarion/bloom/issues/581), plus the decisions below. There is no separate design document.

## Decisions

Confirmed by Aquarion:

- Playback starts from the latest page of each account, not the age cut-off or a saved place.

From the ticket:

- Existing cut-offs, mute words and content-warning settings still apply. The account endpoint and `shouldSkipPost` already do this.
- Posts are sorted by date and interleaved between accounts.
- Posts that arrive during playback go on the end.
- At the end of the queue, wait for new posts.

Proposed, and open to change at review:

- Oldest first.
- A "Sequential" item under "Feed" in the left bar, at `/feed/sequential`.
- Poll every 60 seconds. The server caches each timeline for 120 seconds (`TIMELINE_TTL` in both feed services), so a new post can take about 3 minutes to appear. This plan leaves that cache alone.
- A boost is dated by when it was boosted, as the age cut-off already does. Otherwise a boost of a three-year-old post would always play first.
- An account's *first* page is merged into the unplayed queue by date, even if it arrives late. Every later page is appended.

Accepted limit: each poll reads only the latest page. If an account gets more than one page of posts between polls (say, while a laptop sleeps), the older ones are missed.

## Global Constraints

- The standard feed at `/feed` must behave exactly as it does now. Existing tests in `useFeedQueue.test.ts` and `feed.test.tsx` pass unedited, except for adding the new `mode` prop to `defaultProps`.
- No new dependencies, migrations or config keys.
- Poll interval: `60_000` ms. Start deadline: `10_000` ms. Request timeout: `45_000` ms (Octane stops requests at 30 seconds).
- Queue limit: the existing `feedBufferSize` prop (200 by default).
- Copy, verbatim: `Sequential` (left bar), `Sequential feed` (page title), `You're up to date`, `New posts will appear here as they arrive.`, `Trying to reach your accounts…`
- Use Wayfinder route functions for links, not hardcoded URLs.
- Before each commit: `npx biome format --write resources/`, `npx eslint <changed files>`, `npx tsc --noEmit`, and `vendor/bin/pint --dirty --format agent` if PHP changed.

## Review Focus

1. **Polling returns posts that have already played.** Playback history keeps only 50 posts, but every poll returns each account's whole latest page. Nothing should play twice. (Task 2)
2. **Someone continues a thread after its first post has played.** On Bluesky the server folds the new posts into the first one, which has already been seen. The new posts should still play. (Task 2)
3. **The queue is full**, for example after being paused overnight. Posts that don't fit must stay eligible for a later poll, not be marked as seen and lost. (Task 2)
4. **One account is slow or down at the start.** The others should start within 10 seconds, and the late account should join when it answers. (Tasks 2 and 3)
5. **The feed has caught up and the viewer wants to leave or go back.** The normal controls only exist while a post is showing, so the waiting screen needs its own. (Task 4)

## File Structure

| File | Responsibility |
|---|---|
| `resources/js/lib/playback.ts` (new) | Moving through a `path` of posts: advance, go back, skip to. Shared by both modes. |
| `resources/js/lib/fetchAccountPage.ts` (new) | One request to `/feed/accounts/{id}`, with login redirect and failure reporting. Shared. |
| `resources/js/lib/shouldSkipPost.ts` (new) | The "skip" content-warning filter. Shared. |
| `resources/js/lib/sequentialQueue.ts` (new) | Pure reducer: ordering, seen posts, queue limit, when to start. |
| `resources/js/hooks/useSequentialQueue.ts` (new) | Timers and requests. Same return shape as `useFeedQueue`. |
| `resources/js/components/feed/CaughtUpScreen.tsx` (new) | The waiting screen. |
| `resources/js/test/make-post.ts` (new) | Post factory for the new tests. |
| `resources/js/hooks/useFeedQueue.ts` | Uses the three shared modules. |
| `resources/js/lib/feedDedup.ts` | Exports its post key. |
| `resources/js/pages/feed.tsx` | Chooses the mode. |
| `resources/js/components/app-sidebar-contents.tsx` | Left bar item. |
| `routes/web.php`, `app/Http/Controllers/FeedController.php` | New address and `mode` prop. |

---

### Task 1: Extract the parts both modes share

A refactor with no behaviour change. The existing tests are the safety net.

**Files:**
- Create: `resources/js/lib/playback.ts`, `resources/js/lib/fetchAccountPage.ts`, `resources/js/lib/shouldSkipPost.ts`
- Modify: `resources/js/hooks/useFeedQueue.ts`, `resources/js/lib/feedDedup.ts`
- Test: `resources/js/lib/fetchAccountPage.test.ts`

**Interfaces:**
- Produces:

```ts
// lib/playback.ts
export type Playback = { path: Post[]; position: number };
export function advancePlayback<S extends Playback>(state: S): S;
export function goBackPlayback<S extends Playback>(state: S): S;
export function skipToInPlayback<S extends Playback>(state: S, postId: string): S;

// lib/fetchAccountPage.ts
export type AccountPage = {
    accountId: number;
    posts: Post[];
    nextCursor: string | null; // on failure, the cursor that was attempted
    failed: boolean;
    gone: boolean; // 403 or 404: the account has been disconnected
};
export function fetchAccountPage(
    accountId: number,
    cursor: string | null,
    options?: { timeout?: number },
): Promise<AccountPage>;

// lib/shouldSkipPost.ts
export function shouldSkipPost(
    post: Post,
    cwBehavior: ContentBehavior,
    sensitiveMediaBehavior: ContentBehavior,
): boolean;

// lib/feedDedup.ts
export function postKey(post: Post): string; // post.original_url || post.id
```

- [ ] **Step 1: Write the failing test** in `fetchAccountPage.test.ts`, mocking `axios` and `router` as `useFeedQueue.test.ts` does

```ts
it.each([403, 404])('reports a %i as gone', async (status) => {
    vi.mocked(axios.isAxiosError).mockReturnValue(true);
    vi.mocked(axios.get).mockRejectedValue({ response: { status } });

    expect(await fetchAccountPage(1, null)).toMatchObject({
        accountId: 1,
        posts: [],
        failed: true,
        gone: true,
    });
});

it('does not report a server error as gone', async () => {
    vi.mocked(axios.isAxiosError).mockReturnValue(true);
    vi.mocked(axios.get).mockRejectedValue({ response: { status: 503 } });

    expect(await fetchAccountPage(1, 'c')).toMatchObject({
        failed: true,
        gone: false,
        nextCursor: 'c',
    });
});

it('passes a timeout only when asked', async () => {
    vi.mocked(axios.get).mockResolvedValue({
        data: { posts: [], next_cursor: null },
    });

    await fetchAccountPage(1, null, { timeout: 45_000 });

    expect(axios.get).toHaveBeenCalledWith('/feed/accounts/1', {
        params: undefined,
        headers: { Accept: 'application/json' },
        timeout: 45_000,
    });
});
```

- [ ] **Step 2: Run it and see it fail**

Run: `npx vitest run resources/js/lib/fetchAccountPage.test.ts`
Expected: FAIL, module not found.

- [ ] **Step 3: Move the code out of `useFeedQueue.ts`**

Move the `advance`, `go_back` and `skip_to` reducer bodies and `HISTORY_CAP` to `playback.ts`; `fetchAccount` to `fetchAccountPage.ts`, adding `gone` and `options`; and `shouldSkipPost` to its own file. Keep the comments with the code they explain. Change the log prefix to `[feed]`. Replace the two inline `post.original_url || post.id` expressions in `feedDedup.ts` with `postKey`. `useFeedQueue` ignores `gone`.

- [ ] **Step 4: Run the new and existing tests**

Run: `npx vitest run resources/js/lib resources/js/hooks/useFeedQueue.test.ts resources/js/pages/feed.test.tsx`
Expected: PASS, with no edits to existing tests.

- [ ] **Step 5: Commit**

```bash
git add resources/js/lib resources/js/hooks/useFeedQueue.ts
git commit -m "♻️ Share feed playback and fetching between modes (#581)"
```

---

### Task 2: The sequential queue reducer

**Files:**
- Create: `resources/js/lib/sequentialQueue.ts`, `resources/js/test/make-post.ts`
- Test: `resources/js/lib/sequentialQueue.test.ts`

**Interfaces:**
- Consumes: `Playback` and its three functions, `postKey`, `dedupeAgainstHistory(incoming, history, bufferSize)`.
- Produces:

```ts
export type SequentialState = Playback & {
    started: boolean;
    deadlinePassed: boolean;
    totalAccounts: number;
    seen: ReadonlySet<string>;     // post keys that must not be queued again
    settled: ReadonlySet<number>;  // accounts that have answered at all, even with a failure
    loaded: ReadonlySet<number>;   // accounts whose first page has been merged
    failed: ReadonlySet<number>;   // accounts whose latest request failed
};
export type SequentialAction =
    | { type: 'page'; accountId: number; posts: Post[]; failed: boolean; limit: number }
    | { type: 'start_deadline' }
    | { type: 'advance' }
    | { type: 'go_back' }
    | { type: 'skip_to'; postId: string };
export function createSequentialState(totalAccounts: number): SequentialState;
export function sequentialReducer(state: SequentialState, action: SequentialAction): SequentialState;
export function timelineTime(post: Post): number;

// test/make-post.ts
export function makePost(overrides: Partial<Post> & { id: string }): Post;
```

`makePost` has the same defaults as the helper in `feed.test.tsx`, with a fixed `created_at` of `2026-06-01T12:00:00Z`, `original_url` of `https://example.com/${id}`, and `body` equal to the id.

**Rules the reducer follows for a `page`:**

1. A failed page changes only `settled` and `failed`. A successful one clears `failed` for that account.
2. Drop posts whose key is in `seen`. If a dropped post has a `thread`, take its entries that are marked `in_timeline` and aren't in `seen`, and treat each as a post of its own. _(Changed after review: the first version went by author, which lost replies from other people the viewer follows.)_
3. Pass what's left through `dedupeAgainstHistory` against the whole `path`, uncapped, then sort oldest first by `timelineTime`.
4. If the account isn't in `loaded`, insert each post before the first *unplayed* post with a later `timelineTime`. Otherwise append. Before `started`, the whole `path` is unplayed. After it, only posts beyond `position` are.
5. Cut the unplayed part to `limit` from the end.
6. Add the keys of every post offered, including fuzzy duplicates and all `thread` entries, to `seen`. Then remove the keys (and thread entries' keys) of everything cut in rule 5, including posts queued earlier.

After every action, `started` becomes true once either every account has settled, or `deadlinePassed` is true and `path` isn't empty. It never goes back to false. Copy the sets rather than changing them, because React runs reducers twice in strict mode.

- [ ] **Step 1: Write the failing tests**

```ts
const at = (minute: number) =>
    `2026-06-01T12:${String(minute).padStart(2, '0')}:00Z`;
const post = (id: string, minute: number, rest: Partial<Post> = {}) =>
    makePost({ id, created_at: at(minute), ...rest });
const page = (
    accountId: number,
    posts: Post[],
    rest: { failed?: boolean; limit?: number } = {},
): SequentialAction => ({
    type: 'page', accountId, posts, failed: false, limit: 200, ...rest,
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

it("plays an author's new thread posts after the head has been seen", () => {
    const head = post('head', 1);
    const reply = post('reply', 2, { author_handle: '@other@example.com' });
    const more = post('more', 3);
    const state = run(
        createSequentialState(1),
        page(1, [head]),
        page(1, [{ ...head, thread: [head, reply, more] }]),
        page(1, [{ ...head, thread: [head, reply, more] }]),
    );
    expect(ids(state)).toEqual(['head', 'more']);
});

it('does not pull thread posts out of a boost', () => {
    const head = post('head', 1, { boosted_by: 'Sam' });
    const state = run(
        createSequentialState(1),
        page(1, [head]),
        page(1, [{ ...head, thread: [head, post('more', 3)] }]),
    );
    expect(ids(state)).toEqual(['head']);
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
```

- [ ] **Step 2: Run them and see them fail**

Run: `npx vitest run resources/js/lib/sequentialQueue.test.ts`
Expected: FAIL, module not found.

- [ ] **Step 3: Implement `sequentialQueue.ts` and `make-post.ts`** to the interfaces and rules above

`timelineTime` is `Date.parse(post.boosted_by_created_at ?? post.created_at)`, or `0` if that isn't a number. The other three actions call the `playback.ts` functions.

- [ ] **Step 4: Run them and see them pass**

Run: `npx vitest run resources/js/lib/sequentialQueue.test.ts`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add resources/js/lib resources/js/test/make-post.ts
git commit -m "✨ Add the sequential queue's ordering rules (#581)"
```

---

### Task 3: The hook that loads and polls

**Files:**
- Create: `resources/js/hooks/useSequentialQueue.ts`
- Modify: `resources/js/hooks/useFeedQueue.ts` (export its return type)
- Test: `resources/js/hooks/useSequentialQueue.test.ts`

**Interfaces:**
- Consumes: `fetchAccountPage`, `shouldSkipPost`, `sequentialReducer`, `createSequentialState`.
- Produces: `export type FeedQueue = ReturnType<typeof useFeedQueue>` in `useFeedQueue.ts`, and

```ts
export function useSequentialQueue(options: {
    accounts: { id: number }[];
    cwBehavior?: ContentBehavior;            // default 'blur'
    sensitiveMediaBehavior?: ContentBehavior; // default 'blur'
    bufferSize?: number;                     // default 200
}): FeedQueue;
```

`current` is `null` and `queue` is empty until the reducer has started. `loadedAccounts` is `settled.size`.

- [ ] **Step 1: Write the failing tests** with fake timers and mocked `axios` and `router`

Use `vi.useFakeTimers()` in `beforeEach`, `vi.useRealTimers()` in `afterEach`, and `await act(() => vi.advanceTimersByTimeAsync(ms))` to move time. `respond(accountId, fn)` is a local helper that routes `axios.get` by URL.

```ts
it('polls every account each minute without a cursor and appends new posts', async () => {
    let posts = [a];
    respond(1, () => Promise.resolve({ data: { posts, next_cursor: 'older' } }));
    const { result } = renderHook(() => useSequentialQueue({ accounts: oneAccount }));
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
    respond(1, () => Promise.resolve({ data: { posts: [a], next_cursor: null } }));
    respond(2, () => new Promise(() => {}));
    const { result } = renderHook(() => useSequentialQueue({ accounts: twoAccounts }));
    await tick(9_999);
    expect(result.current.current).toBeNull();
    expect(result.current.loadedAccounts).toBe(1);
    await tick(1);
    expect(result.current.current?.id).toBe('a');
});
```

Write these four in the same style, one test each:

| Test name | Assertions |
|---|---|
| `retries a failed first load after 1 and 5 seconds, then on each poll` | With every request failing: 1 call at 0 s, 2 at 1 s, 3 at 6 s, still 3 at 59 s, 4 at 60 s. `failedAccounts` is 1. After a success, it's 0. |
| `does not start a second request while one is in flight` | With a request that never resolves: 1 call after 180 s. |
| `stops polling an account that is gone` | With a 404: 1 call after 180 s, `failedAccounts` 0, `loadedAccounts` 1. |
| `stops polling when unmounted` | After `unmount()`, no more calls in 180 s. |

Also add `applies the skip preference to polled posts`: with `cwBehavior: 'skip'`, a polled post with `cw_text: 'x'` never reaches `queue`.

- [ ] **Step 2: Run them and see them fail**

Run: `npx vitest run resources/js/hooks/useSequentialQueue.test.ts`
Expected: FAIL, module not found.

- [ ] **Step 3: Implement the hook**

One effect keyed on `accounts` starts the first load for each account, a 60-second `setInterval`, and a 10-second `setTimeout` that dispatches `start_deadline`. Its cleanup clears them and ignores late responses. Always call `fetchAccountPage(id, null, { timeout: 45_000 })`.

Keep the in-flight and gone sets as variables inside the effect, not refs, or strict mode's second mount will think the first mount's requests are still running. A pending 1-second or 5-second retry counts as in flight. Dispatch each failure as it happens, so a broken account doesn't hold up the start. Dispatch a gone account as an empty, successful page.

- [ ] **Step 4: Run them and see them pass**

Run: `npx vitest run resources/js/hooks`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add resources/js/hooks
git commit -m "✨ Load and poll accounts for sequential mode (#581)"
```

---

### Task 4: The page and its address

**Files:**
- Create: `resources/js/components/feed/CaughtUpScreen.tsx`
- Modify: `routes/web.php`, `app/Http/Controllers/FeedController.php`, `resources/js/pages/feed.tsx`
- Test: `tests/Feature/Feed/FeedControllerTest.php`, `resources/js/pages/feed.test.tsx`

**Interfaces:**
- Consumes: `useSequentialQueue`, `FeedQueue`.
- Produces: route `feed.sequential` at `/feed/sequential`; the `mode: 'standard' | 'sequential'` prop on the `feed` page; and

```ts
export function CaughtUpScreen(props: {
    unreachable: boolean; // every account's latest request failed
    canGoBack: boolean;
    onGoBack: () => void;
    panelOpen: boolean;
    onTogglePanel: () => void;
    onPanelOpenChange: (open: boolean) => void;
}): JSX.Element;
```

- [ ] **Step 1: Write the failing PHP tests**

```php
it('renders the feed page in sequential mode', function () {
    $user = User::factory()->withPasskey()->create();

    $this->actingAs($user)->withoutVite()->get('/feed/sequential')
        ->assertInertia(fn ($page) => $page->component('feed', false)
            ->where('mode', 'sequential')
            ->has('accounts')
        );
});

it('renders the ordinary feed in standard mode', function () {
    $user = User::factory()->withPasskey()->create();

    $this->actingAs($user)->withoutVite()->get(route('feed'))
        ->assertInertia(fn ($page) => $page->where('mode', 'standard'));
});

it('redirects guests from sequential mode to login', function () {
    $this->get(route('feed.sequential'))->assertRedirect(route('login'));
});
```

- [ ] **Step 2: Run them and see them fail**

Run: `php artisan test --compact tests/Feature/Feed/FeedControllerTest.php`
Expected: the three new tests FAIL.

- [ ] **Step 3: Add the route and controller method**

Add `Route::get('feed/sequential', [FeedController::class, 'sequential'])->name('feed.sequential');` beside `feed`, in the same middleware group. `index` and `sequential` both return a private `renderFeed(Request $request, string $mode): Response` holding the current props plus `mode`.

- [ ] **Step 4: Run them and see them pass**

Run: `php artisan test --compact tests/Feature/Feed/FeedControllerTest.php`
Expected: PASS

- [ ] **Step 5: Write the failing page tests**

Add `mode: 'standard' as const` to `defaultProps`, then a `describe('Feed in sequential mode')` block. The file mocks `gsap`, so `handleAdvance` never moves the queue. For the tests that need to reach the end, mock an empty response instead.

```tsx
it("says you're up to date when there is nothing to play", async () => {
    vi.mocked(axios.get).mockResolvedValue({ data: { posts: [], next_cursor: null } });
    render(<Feed {...defaultProps} mode="sequential" />);

    expect(await screen.findByText("You're up to date")).toBeInTheDocument();
    expect(screen.getByText('New posts will appear here as they arrive.')).toBeInTheDocument();
    expect(screen.queryByText(/No posts — connect an account/)).not.toBeInTheDocument();
});

it('keeps navigation available while waiting', async () => {
    vi.mocked(axios.get).mockResolvedValue({ data: { posts: [], next_cursor: null } });
    render(<Feed {...defaultProps} mode="sequential" />);

    fireEvent.click(await screen.findByRole('button', { name: 'Open navigation' }));
    expect(screen.getByTestId('sidebar-panel')).toHaveAttribute('data-open', 'true');
    expect(screen.getByRole('button', { name: 'Previous' })).toBeDisabled();
});

it('does not claim to be up to date when no account can be reached', async () => {
    vi.mocked(axios.get).mockRejectedValue(new Error('down'));
    render(<Feed {...defaultProps} mode="sequential" />);

    expect(await screen.findByText('Trying to reach your accounts…')).toBeInTheDocument();
    expect(screen.queryByText("You're up to date")).not.toBeInTheDocument();
});

it('asks for an account when none is connected', () => {
    render(<Feed {...defaultProps} accounts={[]} mode="sequential" />);
    expect(screen.getByText(/No posts — connect an account/)).toBeInTheDocument();
});

it('plays the oldest post first', async () => {
    vi.mocked(axios.get).mockResolvedValue({
        data: {
            posts: [makePost('new', '2026-06-01T12:00:00Z'), makePost('old', '2026-06-01T11:00:00Z')],
            next_cursor: null,
        },
    });
    vi.mocked(PostContent).mockClear();
    render(<Feed {...defaultProps} mode="sequential" />);

    await waitFor(() => expect(PostContent).toHaveBeenCalled());
    expect(vi.mocked(PostContent).mock.lastCall?.[0].post.id).toBe('old');
});
```

Add one more, `puts the next queued post behind the current one`. Change the file's `PostBackground` mock to a `vi.fn(() => null)`, render the two posts above, and assert that `PostBackground` was called with `post.id` `'new'`.

- [ ] **Step 6: Run them and see them fail**

Run: `npx vitest run resources/js/pages/feed.test.tsx`
Expected: the new tests FAIL.

- [ ] **Step 7: Implement the page**

- Hooks can't be called conditionally, so `Feed` renders either `StandardFeed` or `SequentialFeed`. Each calls its own hook and renders `FeedView` with a `feedQueue: FeedQueue` prop and `mode`.
- In sequential mode, the lower background is `queue[0] ?? current` instead of `nextBackground ?? current`. `nextBackground` is captured during the previous transition, so at the live edge it's out of date and the wrong background would flash. Leave the standard mode as it is.
- When `current` is null, no account is still loading and `totalAccounts > 0`, sequential mode shows `AccountFailureBanner` and `CaughtUpScreen`. `unreachable` is `failedAccounts === totalAccounts`.
- `CaughtUpScreen` reuses the "Open navigation" and "Previous" button markup from `FeedChrome`, and renders `FeedSidebarPanel`.
- The page title is `Sequential feed` in sequential mode, on the waiting screen too.

- [ ] **Step 8: Run them and see them pass**

Run: `npx vitest run resources/js/pages/feed.test.tsx && npx tsc --noEmit`
Expected: PASS, no type errors.

- [ ] **Step 9: Commit**

```bash
git add routes/web.php app/Http/Controllers/FeedController.php resources/js tests/Feature/Feed
git commit -m "✨ Add the sequential feed page (#581)"
```

---

### Task 5: The left bar item, a browser test and release notes

**Files:**
- Modify: `resources/js/components/app-sidebar-contents.tsx`, `resources/docs/changelog.md`, `README.md`
- Test: `resources/js/components/app-sidebar-contents.test.tsx`, `tests/Browser/SequentialFeedTest.php` (new)

**Interfaces:**
- Consumes: route `feed.sequential`, imported as `sequential` from `@/routes/feed` after `php artisan wayfinder:generate`.

- [ ] **Step 1: Write the failing tests**

```tsx
describe('AppSidebarContents — feed modes', () => {
    it('lists Sequential straight after Feed', () => {
        renderSidebar();

        const names = screen.getAllByRole('link').map((l) => l.textContent);
        expect(names[names.indexOf('Feed') + 1]).toBe('Sequential');
        expect(screen.getByRole('link', { name: 'Sequential' })).toHaveAttribute(
            'href',
            '/feed/sequential',
        );
    });
});
```

```php
test('sequential mode plays to the end, then waits with navigation available', function () {
    $user = User::factory()->withPasskey()->create();
    $account = SocialAccount::factory()->for($user)->create([
        'provider' => 'mastodon',
        'instance_url' => 'https://first.example',
        'handle' => '@reader@first.example',
    ]);
    FakeMastodon::fakeTimelines([
        [$account, [FakeMastodon::status('101', 'The only post', now()->subMinutes(5)->toIso8601String())]],
    ]);

    $this->actingAs($user);

    visit('/feed/sequential')
        ->click('[aria-label="Next"]')
        ->assertSee("You're up to date")
        ->click('[aria-label="Open navigation"]')
        ->assertSee('Sequential')
        ->assertNoJavaScriptErrors();
});
```

- [ ] **Step 2: Run the sidebar test and see it fail**

Run: `npx vitest run resources/js/components/app-sidebar-contents.test.tsx`
Expected: the new test FAILS.

- [ ] **Step 3: Add the item**

Add `{ title: 'Sequential', href: sequential(), icon: ListOrdered }` after `Feed` in `platformNavItems`, with `ListOrdered` from `lucide-react`.

- [ ] **Step 4: Run both and see them pass**

Run: `npx vitest run resources/js/components/app-sidebar-contents.test.tsx && npm run build && ./vendor/bin/pest tests/Browser/SequentialFeedTest.php`
Expected: PASS

- [ ] **Step 5: Add the release notes**

At the top of the changelog, under a new `## <release date> — Milestone 1.21 - Sequential mode` heading (Aquarion can change the number in review), and update `last_updated`:

> - **Sequential mode** — a new item in the left bar plays your timeline in order. It starts with the latest posts from each account, oldest first, then stays live and adds new posts to the end as they arrive. When you've caught up, it waits for more.

Add to the README's feature list: `- Sequential mode, which plays recent posts oldest first and then stays live`

- [ ] **Step 6: Run everything once**

Run: `npx vitest run && ./vendor/bin/pest && npm run lint:check && npm run format:check && npx tsc --noEmit`
Expected: PASS

- [ ] **Step 7: Commit**

```bash
git add resources tests/Browser/SequentialFeedTest.php README.md
git commit -m "✨ Add sequential mode to the left bar (#581)"
```
