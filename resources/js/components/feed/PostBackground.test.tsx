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
        const img = container.querySelector('img');
        expect(img?.classList.contains('[image-animation:stopped]')).toBe(true);
        expect(img?.classList.contains('object-center')).toBe(true);
    });

    it('ignores a stale banner load after the src changes', () => {
        vi.spyOn(CSS, 'supports').mockReturnValue(false);
        const loaders: Array<() => void> = [];
        const draw = vi.fn();
        vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({
            drawImage: draw,
        } as unknown as CanvasRenderingContext2D);
        vi.stubGlobal(
            'Image',
            class {
                naturalWidth = 1;
                naturalHeight = 1;
                set onload(fn: (() => void) | null) {
                    if (fn) {
                        loaders.push(fn);
                    }
                }
                set src(_: string) {}
            },
        );

        const { rerender } = render(
            <PostBackground post={post} reduceMotion />,
        );
        rerender(
            <PostBackground
                post={{ ...post, author_banner: 'https://x.test/c.gif' }}
                reduceMotion
            />,
        );
        loaders[0]();
        expect(draw).not.toHaveBeenCalled();
        loaders[1]();
        expect(draw).toHaveBeenCalledTimes(1);
        vi.unstubAllGlobals();
    });
});
