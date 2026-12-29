import { useEffect, useRef } from 'react';
import { postDisplayColors } from '@/lib/post-colors';
import { cn } from '@/lib/utils';
import type { Post } from '@/types/post';

const bannerStyle = {
    opacity: 0.7,
    filter: 'blur(24px)',
    transform: 'scale(1.1)',
};
const bannerClass = 'h-full w-full object-cover object-center';

/**
 * CSS Images Animation: `image-animation: stopped` renders the first frame.
 * ponytail: canvas fallback can be deleted once all target browsers support it.
 */
const supportsImageAnimation = (): boolean =>
    typeof CSS !== 'undefined' &&
    typeof CSS.supports === 'function' &&
    CSS.supports('image-animation', 'stopped');

/**
 * Draws the first frame of the banner so animated GIFs stay still.
 */
function StillBanner({ src }: { src: string }) {
    const canvasRef = useRef<HTMLCanvasElement>(null);

    useEffect(() => {
        const img = new Image();
        let cancelled = false;
        img.onload = () => {
            if (cancelled) {
                return;
            }

            const canvas = canvasRef.current;

            if (!canvas) {
                return;
            }

            canvas.width = img.naturalWidth;
            canvas.height = img.naturalHeight;
            canvas.getContext('2d')?.drawImage(img, 0, 0);
        };
        img.src = src;

        return () => {
            cancelled = true;
            img.onload = null;
        };
    }, [src]);

    return (
        <canvas
            ref={canvasRef}
            data-testid="still-banner"
            className={bannerClass}
            style={bannerStyle}
        />
    );
}

export function PostBackground({
    post,
    reduceMotion = false,
}: {
    post: Post;
    reduceMotion?: boolean;
}) {
    const colors = postDisplayColors(post);

    return (
        <div
            className="absolute inset-0 overflow-hidden"
            style={colors ? { backgroundColor: colors.background } : undefined}
        >
            {post.author_banner && (
                <div className="pointer-events-none absolute inset-0 z-0">
                    {reduceMotion && !supportsImageAnimation() ? (
                        <StillBanner src={post.author_banner} />
                    ) : (
                        <img
                            src={post.author_banner}
                            alt=""
                            className={cn(
                                bannerClass,
                                reduceMotion && '[image-animation:stopped]',
                            )}
                            style={bannerStyle}
                        />
                    )}
                </div>
            )}
        </div>
    );
}
