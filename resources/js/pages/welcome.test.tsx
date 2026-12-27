import { fireEvent, render, screen } from '@testing-library/react';
import { gsap } from 'gsap';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { usePrefersReducedMotion } from '@/hooks/usePrefersReducedMotion';
import { trackEvent } from '@/lib/matomo';
import type { Post } from '@/types/post';
import Welcome from './welcome';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
        onClick,
    }: {
        href: string | { url: string };
        children: ReactNode;
        onClick?: () => void;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} onClick={onClick}>
            {children}
        </a>
    ),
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

vi.mock('@/hooks/usePrefersReducedMotion', () => ({
    usePrefersReducedMotion: vi.fn(),
}));

vi.mock('@/lib/matomo', () => ({
    trackEvent: vi.fn(),
}));

vi.mock('@/components/feed/PostBackground', () => ({
    PostBackground: () => null,
}));
vi.mock('@/components/feed/PostContent', () => ({
    PostContent: ({
        post,
        onAdvance,
        reduceMotion,
    }: {
        post: Post;
        onAdvance?: () => void;
        reduceMotion?: boolean;
    }) => (
        <button
            type="button"
            onClick={onAdvance}
            data-reduce-motion={reduceMotion}
        >
            finish {post.id}
        </button>
    ),
}));
vi.mock('@/components/feed/Attribution', () => ({ Attribution: () => null }));
vi.mock('@/components/feed/SourceBadge', () => ({ SourceBadge: () => null }));
vi.mock('@/components/feed/ProgressBar', () => ({ ProgressBar: () => null }));
vi.mock('@/routes', () => ({
    register: () => ({ url: '/register', method: 'get' }),
    login: () => ({ url: '/login', method: 'get' }),
}));

const makePost = (id: string): Post => ({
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
    created_at: new Date().toISOString(),
    original_url: 'https://example.com',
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

describe('Welcome', () => {
    beforeEach(() => {
        vi.mocked(usePrefersReducedMotion).mockReturnValue(false);
    });

    it('tracks a signup-click event when the sign up link is clicked', () => {
        render(<Welcome initialPosts={[makePost('1')]} canRegister />);

        fireEvent.click(screen.getByText('Sign up'));

        expect(trackEvent).toHaveBeenCalledWith('welcome', 'signup-click');
    });

    it('does not render the sign up link when registration is closed', () => {
        render(<Welcome initialPosts={[makePost('1')]} canRegister={false} />);

        expect(screen.queryByText('Sign up')).not.toBeInTheDocument();
    });

    it('says which server the posts come from, and that the views are not its own', () => {
        render(
            <Welcome
                initialPosts={[{ ...makePost('1'), feed_name: 'some.example' }]}
            />,
        );

        expect(
            screen.getByText(
                'Public posts from some.example. Views are the authors’ own, not necessarily Bloom’s or some.example’s.',
            ),
        ).toBeInTheDocument();
    });

    it('says who makes Bloom and what it costs', () => {
        render(<Welcome initialPosts={[makePost('1')]} />);

        const maker = screen.getByRole('link', { name: 'Istic co' });

        expect(maker).toHaveAttribute('href', 'https://istic.co');
        expect(maker.closest('p')).toHaveTextContent(
            'Bloom is a product of Istic co, and basic access will remain free, with possible premium subscription features in the future.',
        );
    });

    it('does not credit a server when a post has none', () => {
        render(<Welcome initialPosts={[makePost('1')]} />);

        expect(screen.queryByText(/Public posts from/)).not.toBeInTheDocument();
    });

    it('moves on as soon as an image post reports its images are done', () => {
        const imagePost: Post = {
            ...makePost('photo'),
            media: [
                {
                    type: 'image',
                    url: 'https://example.com/1.jpg',
                    preview_url: null,
                    alt_text: null,
                },
            ],
        };
        // Run the transition's callback straight away in place of a real timeline.
        const timeline = {
            to: vi.fn().mockReturnThis(),
            fromTo: vi.fn().mockReturnThis(),
            call: vi.fn((callback: () => void) => {
                callback();

                return timeline;
            }),
        };
        vi.mocked(gsap.timeline).mockReturnValueOnce(
            timeline as unknown as gsap.core.Timeline,
        );

        render(<Welcome initialPosts={[imagePost, makePost('next')]} />);
        fireEvent.click(screen.getByText('finish photo'));

        expect(screen.getByText('finish next')).toBeInTheDocument();
    });

    it.each([
        { reduceMotion: false, scales: [1.3, 0.7], blur: 'blur(8px)' },
        { reduceMotion: true, scales: [1, 1], blur: 'blur(0px)' },
    ])(
        'zooms and blurs between posts only without reduced motion ($reduceMotion)',
        ({ reduceMotion, scales, blur }) => {
            vi.mocked(usePrefersReducedMotion).mockReturnValue(reduceMotion);
            const timeline = {
                to: vi.fn().mockReturnThis(),
                call: vi.fn().mockReturnThis(),
                fromTo: vi.fn().mockReturnThis(),
            };
            vi.mocked(gsap.timeline).mockReturnValueOnce(
                timeline as unknown as gsap.core.Timeline,
            );

            render(<Welcome initialPosts={[makePost('1'), makePost('2')]} />);
            const post = screen.getByText('finish 1');
            fireEvent.click(post);

            expect(post).toHaveAttribute(
                'data-reduce-motion',
                String(reduceMotion),
            );
            expect(timeline.to).toHaveBeenCalledWith(
                expect.anything(),
                expect.objectContaining({ scale: scales[0], filter: blur }),
                0,
            );
            expect(timeline.fromTo).toHaveBeenCalledWith(
                expect.anything(),
                expect.objectContaining({ scale: scales[1], filter: blur }),
                expect.anything(),
                0.3,
            );
        },
    );
});
