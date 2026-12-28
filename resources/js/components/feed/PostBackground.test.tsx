import { render } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Post } from '@/types/post';
import { PostBackground } from './PostBackground';

const post = {
    id: 'a',
    author_banner: 'https://x.test/b.gif',
    media: [],
} as unknown as Post;

describe('PostBackground', () => {
    afterEach(() => vi.restoreAllMocks());

    it('renders an animatable img normally', () => {
        const { container } = render(<PostBackground post={post} />);
        expect(container.querySelector('img')).not.toBeNull();
    });

    it('falls back to a still canvas when CSS image-animation is unsupported', () => {
        vi.spyOn(CSS, 'supports').mockReturnValue(false);
        const { container } = render(
            <PostBackground post={post} reduceMotion />,
        );
        expect(container.querySelector('img')).toBeNull();
        expect(container.querySelector('canvas')).not.toBeNull();
    });

    it('stops the img with CSS image-animation when supported', () => {
        vi.spyOn(CSS, 'supports').mockReturnValue(true);
        const { container } = render(
            <PostBackground post={post} reduceMotion />,
        );
        expect(container.querySelector('canvas')).toBeNull();
        expect(container.querySelector('img')?.className).toContain(
            'image-animation:stopped',
        );
    });
});
