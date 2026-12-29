import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { describe, expect, it } from 'vitest';
import { CwStateProvider, useCwState } from '@/hooks/useCwState';
import { nestedCwLike } from '@/lib/cw';
import type { Post } from '@/types/post';
import { Attribution } from './Attribution';

function renderWithCw(children: ReactNode) {
    return render(<CwStateProvider>{children}</CwStateProvider>);
}

const makePost = (overrides: Partial<Post> = {}): Post => ({
    id: 'p1',
    source: 'bluesky',
    source_handle: '@alice.bsky.social',
    source_instance: null,
    author_name: 'Alice',
    author_handle: '@alice.bsky.social',
    author_avatar: '',
    author_banner: null,
    body: 'hello',
    media: [],
    created_at: new Date().toISOString(),
    original_url: 'https://bsky.app/test',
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
    ...overrides,
});

describe('Attribution — CW label leak guard', () => {
    it('does not leak the CW label in the always-visible chrome bar when cwBehavior is blur and unrevealed', () => {
        renderWithCw(
            <Attribution
                post={makePost({
                    cw_text: 'Adult content',
                    cw_is_author_level: true,
                })}
                cwBehavior="blur"
            />,
        );

        expect(screen.queryByTestId('cw-marker')).not.toBeInTheDocument();
    });

    it('shows the CW label once the post has been revealed via a sibling PostContent overlay', async () => {
        // Simulate PostContent's reveal button living in the same CwStateProvider tree
        // as Attribution — both read/write the same shared reveal state.
        function Harness() {
            const post = makePost({
                cw_text: 'Adult content',
                cw_is_author_level: true,
            });

            return (
                <>
                    <Attribution post={post} cwBehavior="blur" />
                    <RevealButton post={post} />
                </>
            );
        }

        function RevealButton({ post }: { post: Post }) {
            const { reveal } = useCwState();

            return (
                <button type="button" onClick={() => reveal(post)}>
                    reveal
                </button>
            );
        }

        const user = userEvent.setup();
        renderWithCw(<Harness />);

        expect(screen.queryByTestId('cw-marker')).not.toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'reveal' }));

        expect(screen.getByTestId('cw-marker')).toBeInTheDocument();
        expect(screen.getByText('Adult content')).toBeInTheDocument();
    });

    it('shows the CW label immediately when cwBehavior is show (no overlay gate exists to leak past)', () => {
        renderWithCw(
            <Attribution
                post={makePost({
                    cw_text: 'Adult content',
                    cw_is_author_level: true,
                })}
                cwBehavior="show"
            />,
        );

        expect(screen.getByTestId('cw-marker')).toBeInTheDocument();
        expect(screen.getByText('Adult content')).toBeInTheDocument();
    });

    it('never shows a post-level (non-author) CW on the chip, even when revealed', async () => {
        // Issue #285: a post-level CW belongs on the post as a tag, not on the author
        // chip — that's true regardless of cwBehavior or reveal state.
        function Harness() {
            const post = makePost({
                cw_text: 'Graphic media',
                cw_is_author_level: false,
            });

            return (
                <>
                    <Attribution post={post} cwBehavior="blur" />
                    <RevealButton post={post} />
                </>
            );
        }

        function RevealButton({ post }: { post: Post }) {
            const { reveal } = useCwState();

            return (
                <button type="button" onClick={() => reveal(post)}>
                    reveal
                </button>
            );
        }

        const user = userEvent.setup();
        renderWithCw(<Harness />);

        await user.click(screen.getByRole('button', { name: 'reveal' }));

        expect(screen.queryByTestId('cw-marker')).not.toBeInTheDocument();
    });

    it('does not leak a whitelisted quoted_post CW label either', () => {
        renderWithCw(
            <Attribution
                post={makePost({
                    quoted_post: {
                        author_name: 'Bob',
                        author_handle: '@bob.bsky.social',
                        author_avatar: '',
                        original_url: 'https://bsky.app/quoted',
                        body: 'quoted body',
                        created_at: null,
                        chip_mentions: [],
                        emojis: {},
                        cw_text: 'Graphic media',
                        cw_is_author_level: false,
                        cw_label_source: 'self',
                        cw_category: 'graphic',
                        sensitive_media: true,
                    },
                })}
                cwBehavior="blur"
            />,
        );

        expect(screen.queryByTestId('cw-marker')).not.toBeInTheDocument();
    });

    it('shows an author-level quoted_post CW label on the quoted author chip when visible', () => {
        renderWithCw(
            <Attribution
                post={makePost({
                    quoted_post: {
                        author_name: 'Bob',
                        author_handle: '@bob.bsky.social',
                        author_avatar: '',
                        original_url: 'https://bsky.app/quoted',
                        body: 'quoted body',
                        created_at: null,
                        chip_mentions: [],
                        emojis: {},
                        cw_text: 'rude content',
                        cw_is_author_level: true,
                        cw_label_source: 'external',
                        cw_category: 'generic',
                        sensitive_media: false,
                    },
                })}
                cwBehavior="show"
            />,
        );

        expect(screen.getByTestId('cw-marker')).toBeInTheDocument();
        expect(screen.getByText('rude content')).toBeInTheDocument();
    });
});

describe('Attribution — who is credited, in what order (#579)', () => {
    const bob = {
        author_name: 'Bob',
        author_handle: '@bob.bsky.social',
        author_avatar: '',
        original_url: 'https://bsky.app/boxed',
        body: 'boxed body',
        created_at: null,
        chip_mentions: [],
        emojis: {},
        cw_text: null,
        cw_is_author_level: false,
        cw_label_source: null,
        cw_category: null,
        sensitive_media: false,
    };
    const replyToBob = { ...bob, media: [] };
    const carol = {
        boosted_by: 'Carol',
        boosted_by_handle: '@carol.bsky.social',
    };

    /** Every avatar and relation icon in the row, in reading order. */
    const row = () =>
        screen
            .getAllByRole('img')
            .map((el) => el.getAttribute('alt') ?? el.getAttribute('title'));

    it.each<[string, Partial<Post>, string[]]>([
        ['a plain post', {}, ['Alice']],
        ['a repost', carol, ['Alice', 'Reposted by', 'Carol']],
        [
            'a Mastodon boost',
            { ...carol, source: 'mastodon' },
            ['Alice', 'Boosted by', 'Carol'],
        ],
        ['a quote', { quoted_post: bob }, ['Alice', 'Quoting', 'Bob']],
        ['a reply', { reply_to: replyToBob }, ['Alice', 'Replying to', 'Bob']],
        [
            'a reposted quote',
            { ...carol, quoted_post: bob },
            ['Alice', 'Quoting', 'Bob', 'Reposted by', 'Carol'],
        ],
        [
            'a reply that also quotes',
            {
                reply_to: replyToBob,
                quoted_post: {
                    ...bob,
                    author_name: 'Dan',
                    author_handle: '@dan.bsky.social',
                },
            },
            ['Alice', 'Replying to', 'Bob', 'Quoting', 'Dan'],
        ],
        [
            'a reposted reply',
            { ...carol, reply_to: replyToBob },
            ['Alice', 'Replying to', 'Bob', 'Reposted by', 'Carol'],
        ],
        [
            'a reply to themselves',
            {
                reply_to: {
                    ...replyToBob,
                    author_name: 'Alice',
                    author_handle: '@alice.bsky.social',
                },
            },
            ['Alice'],
        ],
    ])('credits %s', (_, overrides, expected) => {
        renderWithCw(<Attribution post={makePost(overrides)} />);

        expect(row()).toEqual(expected);
    });

    it('names each relation icon for screen readers', () => {
        renderWithCw(
            <Attribution post={makePost({ ...carol, quoted_post: bob })} />,
        );

        expect(
            screen.getByRole('img', { name: 'Quoting' }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('img', { name: 'Reposted by' }),
        ).toBeInTheDocument();
    });

    it('links the author to the post on screen and the boxed author to theirs', () => {
        renderWithCw(<Attribution post={makePost({ quoted_post: bob })} />);

        expect(screen.getByRole('link', { name: /Alice/ })).toHaveAttribute(
            'href',
            'https://bsky.app/test',
        );
        expect(screen.getByRole('link', { name: /Bob/ })).toHaveAttribute(
            'href',
            'https://bsky.app/boxed',
        );
    });

    it('highlights only the author, and only beside other chips', () => {
        const { container, unmount } = renderWithCw(
            <Attribution post={makePost({ quoted_post: bob })} />,
        );
        const highlighted = container.querySelectorAll('[data-highlighted]');

        expect(highlighted).toHaveLength(1);
        expect(highlighted[0]).toHaveTextContent('Alice');
        unmount();

        const lone = renderWithCw(<Attribution post={makePost()} />);

        expect(lone.container.querySelector('[data-highlighted]')).toBeNull();
    });

    it.each([
        ['quoted_post', 'Quoting'],
        ['reply_to', 'Replying to'],
    ])(
        'leaves out a %s author hidden by a content warning until revealed',
        async (field, label) => {
            const hidden = {
                ...replyToBob,
                cw_text: 'rude content',
                cw_is_author_level: true,
            };

            function RevealButton() {
                const { reveal } = useCwState();

                return (
                    <button
                        type="button"
                        onClick={() => reveal(nestedCwLike(hidden))}
                    >
                        reveal
                    </button>
                );
            }

            const user = userEvent.setup();
            renderWithCw(
                <>
                    <Attribution
                        post={makePost({ [field]: hidden })}
                        cwBehavior="blur"
                    />
                    <RevealButton />
                </>,
            );

            expect(row()).toEqual(['Alice']);

            await user.click(screen.getByRole('button', { name: 'reveal' }));

            expect(row()).toEqual(['Alice', label, 'Bob']);
        },
    );
});
