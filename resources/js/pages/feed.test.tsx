import {
    act,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import axios from 'axios';
import { gsap } from 'gsap';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { PostBackground } from '@/components/feed/PostBackground';
import { PostContent } from '@/components/feed/PostContent';
import { usePrefersReducedMotion } from '@/hooks/usePrefersReducedMotion';
import type { CwCategory, Post } from '@/types/post';
import Feed from './feed';

vi.mock('axios');
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children }: { children: ReactNode }) => <>{children}</>,
    usePage: () => ({ props: { appVersion: null, isProduction: true } }),
}));

vi.mock('gsap', () => ({
    gsap: {
        timeline: vi.fn(() => ({
            to: vi.fn().mockReturnThis(),
            call: vi.fn().mockReturnThis(),
            fromTo: vi.fn().mockReturnThis(),
        })),
        set: vi.fn(),
    },
}));

vi.mock('@/components/feed/PostBackground', () => ({
    PostBackground: vi.fn(() => null),
}));
vi.mock('@/components/feed/PostContent', () => ({
    PostContent: vi.fn(() => null),
}));
vi.mock('@/components/feed/Attribution', () => ({ Attribution: () => null }));
vi.mock('@/components/feed/SourceBadge', () => ({ SourceBadge: () => null }));
vi.mock('@/components/feed/ProgressBar', () => ({ ProgressBar: () => null }));
vi.mock('@/components/feed/QueuePanel', () => ({ QueuePanel: () => null }));
vi.mock('@/components/feed/MentionChips', () => ({ MentionChips: () => null }));
vi.mock('@/components/feed/KeyboardShortcutsOverlay', () => ({
    KeyboardShortcutsOverlay: () => null,
}));
vi.mock('@/components/feed/FeedSidebarPanel', () => ({
    FeedSidebarPanel: ({ open }: { open: boolean }) => (
        <div data-testid="sidebar-panel" data-open={String(open)} />
    ),
}));
vi.mock('@/hooks/useWakeLock', () => ({
    useWakeLock: () => ({
        isSupported: false,
        isActive: false,
        toggle: vi.fn(),
    }),
}));
vi.mock('@/hooks/usePrefersReducedMotion', () => ({
    usePrefersReducedMotion: vi.fn(),
}));
vi.mock('@/lib/debug', () => ({
    registerFeedDebug: vi.fn(),
    setupDebugWindow: vi.fn(),
}));

const makePost = (id: string, created_at?: string): Post => ({
    id,
    source: 'mastodon',
    source_handle: '',
    source_instance: null,
    author_name: 'Test',
    author_handle: '@test@example.com',
    author_avatar: '',
    author_banner: null,
    body: 'hello',
    media: [],
    created_at: created_at ?? new Date().toISOString(),
    original_url: `https://example.com/${id}`,
    link_url: null,
    link_title: null,
    link_description: null,
    link_image: null,
    link_favicon: null,
    link_youtube_id: null,
    reply_to: null,
    quoted_post: null,
    boosted_by: null,
    boosted_by_avatar: null,
    boosted_by_handle: null,
    boosted_by_created_at: null,
    emojis: {},
    hashtags: [],
    chip_mentions: [],
    cw_text: null,
    cw_is_author_level: false,
    cw_label_source: null,
    cw_category: null,
    sensitive_media: false,
});

const oneAccount = [{ id: 1 }];

const defaultProps = {
    mode: 'standard' as const,
    lastMode: 'standard' as const,
    accounts: oneAccount,
    feedBufferSize: 200,
    debugEnabled: false,
    cwBehavior: 'show' as const,
    sensitiveMediaBehavior: 'show' as const,
    cwAuthorWhitelist: [] as string[],
    cwLabelWhitelist: [] as CwCategory[],
    reduceMotion: false,
};

beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(usePrefersReducedMotion).mockReturnValue(false);
});

describe('Feed', () => {
    it.each([
        { preference: null, device: true, expected: true },
        { preference: null, device: false, expected: false },
        { preference: false, device: true, expected: false },
        { preference: true, device: false, expected: true },
    ])(
        'sets reduceMotion=$expected when the preference is $preference and the device setting is $device',
        async ({ preference, device, expected }) => {
            vi.mocked(usePrefersReducedMotion).mockReturnValue(device);
            vi.mocked(PostContent).mockClear();
            vi.mocked(axios.get).mockResolvedValue({
                data: { posts: [makePost('1')], next_cursor: null },
            });

            render(<Feed {...defaultProps} reduceMotion={preference} />);

            await waitFor(() => expect(PostContent).toHaveBeenCalled());
            expect(vi.mocked(PostContent).mock.lastCall?.[0]).toMatchObject({
                reduceMotion: expected,
            });
        },
    );

    it('shows loading progress before any account has responded', () => {
        vi.mocked(axios.get).mockReturnValue(new Promise(() => {}));

        render(<Feed {...defaultProps} />);

        expect(screen.getByText('Loading posts… (0 of 1)')).toBeInTheDocument();
    });

    it('shows the empty state once every account has responded with nothing', async () => {
        vi.mocked(axios.get).mockResolvedValue({
            data: { posts: [], next_cursor: null },
        });

        render(<Feed {...defaultProps} />);

        await waitFor(() =>
            expect(
                screen.getByText(/No posts — connect an account/i),
            ).toBeInTheDocument(),
        );
    });

    it('renders the navigation toggle button (not a link)', async () => {
        vi.mocked(axios.get).mockResolvedValue({
            data: { posts: [makePost('1')], next_cursor: null },
        });

        render(<Feed {...defaultProps} />);

        const btn = await screen.findByRole('button', {
            name: /open navigation/i,
        });
        expect(btn).toBeInTheDocument();
    });

    it('marks the page root with data-reduce-motion when reduced motion is on', async () => {
        vi.mocked(axios.get).mockResolvedValue({
            data: { posts: [makePost('1')], next_cursor: null },
        });

        const { container } = render(<Feed {...defaultProps} reduceMotion />);
        await screen.findByRole('button', { name: /open navigation/i });

        expect(container.querySelector('[data-reduce-motion]')).not.toBeNull();
    });

    it('opens the sidebar panel when the navigation button is clicked', async () => {
        vi.mocked(axios.get).mockResolvedValue({
            data: { posts: [makePost('1')], next_cursor: null },
        });

        render(<Feed {...defaultProps} />);

        const panel = await screen.findByTestId('sidebar-panel');
        expect(panel).toHaveAttribute('data-open', 'false');

        fireEvent.click(
            screen.getByRole('button', { name: /open navigation/i }),
        );

        expect(panel).toHaveAttribute('data-open', 'true');
    });

    it('pressing j fires handleAdvance unconditionally (keyboard nav is not gated on CW overlay state)', async () => {
        const gsapModule = await import('gsap');
        const { gsap } = gsapModule;
        vi.mocked(gsap.timeline).mockClear();

        vi.mocked(axios.get).mockResolvedValue({
            data: {
                posts: [makePost('1'), makePost('2')],
                next_cursor: null,
            },
        });

        render(<Feed {...defaultProps} />);

        await screen.findByRole('button', { name: /open navigation/i });

        fireEvent.keyDown(window, { key: 'j' });

        expect(gsap.timeline).toHaveBeenCalled();
    });

    it('shows a loading spinner until the first post is showing', async () => {
        const { PostContent } = await import('@/components/feed/PostContent');

        vi.mocked(axios.get).mockResolvedValue({
            data: { posts: [makePost('1')], next_cursor: null },
        });

        render(<Feed {...defaultProps} />);

        const overlay = await screen.findByTestId('initial-load-overlay');
        expect(overlay).toHaveClass('opacity-100');
        expect(screen.getByRole('status', { name: /loading/i })).toBeVisible();

        const lastProps = vi.mocked(PostContent).mock.calls.at(-1)?.[0] as
            | { onShown?: () => void }
            | undefined;
        act(() => lastProps?.onShown?.());

        expect(overlay).toHaveClass('opacity-0');
    });

    it('keeps the last post up and keeps checking until there is one to loop to', async () => {
        vi.useFakeTimers();

        try {
            const onlyPost = makePost('1');
            vi.mocked(gsap.timeline).mockClear();
            vi.mocked(axios.get).mockResolvedValue({
                data: { posts: [onlyPost], next_cursor: null },
            });

            render(<Feed {...defaultProps} />);
            await act(() => vi.advanceTimersByTimeAsync(0));
            act(() => vi.mocked(PostContent).mock.lastCall?.[0].onReady?.());

            await act(() => vi.advanceTimersByTimeAsync(8000));
            expect(axios.get).toHaveBeenCalledTimes(2);
            await act(() => vi.advanceTimersByTimeAsync(8000));
            expect(axios.get).toHaveBeenCalledTimes(3);
            expect(vi.mocked(PostContent).mock.lastCall?.[0].post.id).toBe('1');
            expect(
                screen.queryByText("You're up to date"),
            ).not.toBeInTheDocument();
            expect(gsap.timeline).not.toHaveBeenCalled();

            vi.mocked(axios.get).mockResolvedValue({
                data: {
                    posts: [makePost('2'), onlyPost],
                    next_cursor: null,
                },
            });
            await act(() => vi.advanceTimersByTimeAsync(8000));
            await act(() => vi.advanceTimersByTimeAsync(200));
            expect(gsap.timeline).toHaveBeenCalledOnce();
        } finally {
            vi.useRealTimers();
        }
    });
});

describe('Feed in sequential mode', () => {
    it("says you're up to date when there is nothing to play", async () => {
        vi.mocked(axios.get).mockResolvedValue({
            data: { posts: [], next_cursor: null },
        });
        render(<Feed {...defaultProps} mode="sequential" />);

        expect(
            await screen.findByText("You're up to date"),
        ).toBeInTheDocument();
        expect(
            screen.getByText('New posts will appear here as they arrive.'),
        ).toBeInTheDocument();
        expect(
            screen.queryByText(/No posts — connect an account/),
        ).not.toBeInTheDocument();
    });

    it('keeps navigation available while waiting', async () => {
        vi.mocked(axios.get).mockResolvedValue({
            data: { posts: [], next_cursor: null },
        });
        render(<Feed {...defaultProps} mode="sequential" />);

        fireEvent.click(
            await screen.findByRole('button', { name: 'Open navigation' }),
        );
        expect(screen.getByTestId('sidebar-panel')).toHaveAttribute(
            'data-open',
            'true',
        );
    });

    it('does not claim to be up to date when no account can be reached', async () => {
        vi.mocked(axios.get).mockRejectedValue(new Error('down'));
        render(<Feed {...defaultProps} mode="sequential" />);

        expect(
            await screen.findByText('Trying to reach your accounts…'),
        ).toBeInTheDocument();
        expect(screen.queryByText("You're up to date")).not.toBeInTheDocument();
    });

    it('asks for an account when none is connected', () => {
        render(<Feed {...defaultProps} accounts={[]} mode="sequential" />);
        expect(
            screen.getByText(/No posts — connect an account/),
        ).toBeInTheDocument();
    });

    it('plays the oldest post first', async () => {
        vi.mocked(axios.get).mockResolvedValue({
            data: {
                posts: [
                    makePost('new', '2026-06-01T12:00:00Z'),
                    makePost('old', '2026-06-01T11:00:00Z'),
                ],
                next_cursor: null,
            },
        });
        vi.mocked(PostContent).mockClear();
        render(<Feed {...defaultProps} mode="sequential" />);

        await waitFor(() => expect(PostContent).toHaveBeenCalled());
        expect(vi.mocked(PostContent).mock.lastCall?.[0].post.id).toBe('old');
    });

    it('puts the next queued post behind the current one', async () => {
        vi.mocked(axios.get).mockResolvedValue({
            data: {
                posts: [
                    makePost('new', '2026-06-01T12:00:00Z'),
                    makePost('old', '2026-06-01T11:00:00Z'),
                ],
                next_cursor: null,
            },
        });
        vi.mocked(PostBackground).mockClear();
        render(<Feed {...defaultProps} mode="sequential" />);

        await waitFor(() =>
            expect(
                vi
                    .mocked(PostBackground)
                    .mock.calls.map(([props]) => props.post.id),
            ).toContain('new'),
        );
    });

    describe('while waiting for new posts', () => {
        const tick = (ms: number) => act(() => vi.advanceTimersByTimeAsync(ms));
        const respondWith = (...posts: Post[]) =>
            vi.mocked(axios.get).mockResolvedValue({
                data: { posts, next_cursor: null },
            });

        beforeEach(() => {
            vi.useFakeTimers();
            // Runs the step that swaps the post, which the shared mock skips.
            vi.mocked(gsap.timeline).mockImplementation((() => {
                const timeline = {
                    to: () => timeline,
                    fromTo: () => timeline,
                    call: (swap: () => void) => {
                        swap();

                        return timeline;
                    },
                };

                return timeline;
            }) as never);
        });

        afterEach(() => {
            vi.useRealTimers();
        });

        const next = () =>
            fireEvent.click(screen.getByRole('button', { name: 'Next' }));
        const lastPostShown = () => {
            const calls = vi.mocked(PostContent).mock.calls;

            return calls[calls.length - 1][0].post.id;
        };

        // Separate ticks, because the poll has to render before the timer that
        // plays what it found can start.
        const pollAndPlay = async () => {
            await tick(60_000);
            await tick(100);
        };

        it('keeps the last post up and says you are up to date', async () => {
            respondWith(makePost('a'));
            render(<Feed {...defaultProps} mode="sequential" />);
            await tick(0);
            expect(
                screen.queryByText("You're up to date"),
            ).not.toBeInTheDocument();

            next();

            expect(screen.getByText("You're up to date")).toBeInTheDocument();
            expect(lastPostShown()).toBe('a');
            // Part of the feed's controls, which only show along with a post.
            expect(
                screen.getByRole('button', { name: 'Pause' }),
            ).toBeInTheDocument();
        });

        it('moves on by itself when a new post arrives', async () => {
            respondWith(makePost('a'));
            render(<Feed {...defaultProps} mode="sequential" />);
            await tick(0);
            next();

            respondWith(makePost('b'));
            await pollAndPlay();

            expect(lastPostShown()).toBe('b');
            expect(
                screen.queryByText("You're up to date"),
            ).not.toBeInTheDocument();
        });

        it('holds the last post while paused, then moves on when resumed', async () => {
            respondWith(makePost('a'));
            render(<Feed {...defaultProps} mode="sequential" />);
            await tick(0);
            next();
            fireEvent.click(screen.getByRole('button', { name: 'Pause' }));

            respondWith(makePost('b'));
            await pollAndPlay();
            expect(lastPostShown()).toBe('a');

            fireEvent.click(screen.getByRole('button', { name: 'Resume' }));
            await tick(100);
            expect(lastPostShown()).toBe('b');
        });

        it('plays the last post again after going back from it', async () => {
            respondWith(
                makePost('b', '2026-06-01T12:00:00Z'),
                makePost('a', '2026-06-01T11:00:00Z'),
            );
            render(<Feed {...defaultProps} mode="sequential" />);
            await tick(0);
            next();
            await tick(1_000);
            next();
            expect(screen.getByText("You're up to date")).toBeInTheDocument();

            fireEvent.click(screen.getByRole('button', { name: 'Previous' }));
            expect(lastPostShown()).toBe('a');
            await tick(1_000);
            next();

            expect(lastPostShown()).toBe('b');
            expect(
                screen.queryByText("You're up to date"),
            ).not.toBeInTheDocument();
        });

        it('takes the loading overlay away for good, even if no post reported showing', async () => {
            respondWith(makePost('a'));
            render(<Feed {...defaultProps} mode="sequential" />);
            await tick(0);
            const overlay = screen.getByTestId('initial-load-overlay');
            expect(overlay).toHaveClass('opacity-100');

            next();
            expect(overlay).toHaveClass('opacity-0');

            respondWith(makePost('b'));
            await pollAndPlay();
            expect(overlay).toHaveClass('opacity-0');
            expect(lastPostShown()).toBe('b');
        });

        it('takes the loading overlay away when the first post is skipped before showing', async () => {
            respondWith(
                makePost('b', '2026-06-01T12:00:00Z'),
                makePost('a', '2026-06-01T11:00:00Z'),
            );
            render(<Feed {...defaultProps} mode="sequential" />);
            await tick(0);

            next();

            expect(lastPostShown()).toBe('b');
            expect(screen.getByTestId('initial-load-overlay')).toHaveClass(
                'opacity-0',
            );
        });

        it('does not claim to be up to date once no account can be reached', async () => {
            respondWith(makePost('a'));
            render(<Feed {...defaultProps} mode="sequential" />);
            await tick(0);
            next();

            vi.mocked(axios.get).mockRejectedValue(new Error('down'));
            await tick(60_000);

            expect(
                screen.queryByText("You're up to date"),
            ).not.toBeInTheDocument();
            expect(
                screen.getByText('Trying to reach your accounts…'),
            ).toBeInTheDocument();
        });

        it("says you're up to date even if a slow account still hasn't answered", async () => {
            vi.mocked(axios.get).mockImplementation(((url: string) =>
                url === '/feed/accounts/1'
                    ? Promise.resolve({
                          data: { posts: [makePost('a')], next_cursor: null },
                      })
                    : new Promise(() => {})) as never);
            render(
                <Feed
                    {...defaultProps}
                    accounts={[{ id: 1 }, { id: 2 }]}
                    mode="sequential"
                />,
            );
            await tick(10_000);

            next();

            expect(screen.getByText("You're up to date")).toBeInTheDocument();
        });

        it.each([' ', 'k'])('ignores the %j key', async (key) => {
            respondWith();
            render(<Feed {...defaultProps} mode="sequential" />);
            await tick(0);

            fireEvent.keyDown(window, { key });

            respondWith(makePost('b'));
            await tick(60_000);
            expect(
                screen.getByRole('button', { name: 'Pause' }),
            ).toBeInTheDocument();
        });
    });
});
