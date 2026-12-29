import { gsap } from 'gsap';
import { useRef, useState } from 'react';
import { flushSync } from 'react-dom';
import type { Post } from '@/types/post';

export function useFeedTransition({
    current,
    queue,
    advance,
    onEnd,
    initialPosts,
    reduceMotion = false,
}: {
    current: Post | null;
    queue: Post[];
    advance: () => void;
    // Called instead of moving on when nothing is queued, which leaves the
    // current post up. Without it, the feed moves on to an empty screen.
    onEnd?: () => void;
    initialPosts: Post[];
    reduceMotion?: boolean;
}) {
    const bgRef = useRef<HTMLDivElement>(null);
    const contentRef = useRef<HTMLDivElement>(null);
    // The timeline itself only runs 600ms (two sequential 300ms tweens); this
    // adds a 100ms safety buffer so a slightly-late onComplete can't be
    // mistaken for a stuck transition. Don't tighten this to 600 — prevents
    // double-firing and self-heals if GSAP ever fails to fire onComplete at all.
    const transitionEndRef = useRef(0);

    // Bottom background layer shows this post. Updated only in onComplete (after
    // bgRef is back at opacity 1) so it never changes while visible mid-crossfade.
    const [nextBackground, setNextBackground] = useState<Post | null>(
        () => initialPosts[1] ?? initialPosts[0] ?? null,
    );

    const [carouselProgress, setCarouselProgress] = useState<{
        activeIndex: number;
        elapsed: number;
    } | null>(null);

    const handleCarouselProgress = (activeIndex: number, elapsed: number) =>
        setCarouselProgress({ activeIndex, elapsed });

    const resetCarouselProgress = () => setCarouselProgress(null);

    const handleAdvance = () => {
        const bg = bgRef.current;
        const content = contentRef.current;

        if (!bg || !content || Date.now() < transitionEndRef.current) {
            return;
        }

        if (onEnd && queue.length === 0) {
            onEnd();

            return;
        }

        setCarouselProgress(null);

        // advance() shifts queue[0] → current, so queue[1] becomes the new queue[0].
        // Capture now (before the queue changes) to update the bottom layer in onComplete.
        const nextNext: Post | null = queue[1] ?? queue[0] ?? current;

        transitionEndRef.current = Date.now() + 700;

        // Track whether advance() completed so onComplete doesn't update the
        // bottom layer if flushSync threw (GSAP swallows callback exceptions).
        let advanceSucceeded = false;

        // Reduced motion collapses the zoom/blur crossfade to a plain opacity
        // fade — scale and blur are clamped to their identity values rather
        // than branching the timeline into a separate code path.
        const outScale = reduceMotion ? 1 : 1.3;
        const inScale = reduceMotion ? 1 : 0.7;
        const blurAmount = reduceMotion ? '0px' : '8px';

        gsap.timeline({
            // bgRef is back at opacity 1 — safe to update the bottom layer.
            onComplete: () => {
                if (advanceSucceeded) {
                    setNextBackground(nextNext);
                }
            },
        })
            // bg fade matches content zoom-out duration so both finish at t=0.3,
            // making the gsap.set(bg) in the call safe (no running tween to conflict).
            // Reduced motion: no background crossfade — it swaps in the call below.
            .to(
                bg,
                {
                    opacity: 0,
                    duration: reduceMotion ? 0 : 0.3,
                    ease: 'power2.inOut',
                },
                reduceMotion ? 0.3 : 0,
            )
            .to(
                content,
                {
                    scale: outScale,
                    filter: `blur(${blurAmount})`,
                    opacity: 0,
                    duration: 0.3,
                    ease: 'power2.in',
                },
                0,
            )
            .call(
                () => {
                    // No `finally` here — React Compiler can't yet lower a
                    // TryStatement with a finalizer clause and bails out of
                    // optimizing the whole hook. Neither branch below
                    // returns or throws, so falling through to gsap.set
                    // after the try/catch is equivalent.
                    try {
                        flushSync(() => advance());
                        advanceSucceeded = true;
                    } catch (error) {
                        // GSAP swallows exceptions thrown inside .call()
                        // callbacks, so without this the failure vanishes
                        // with no trace. advanceSucceeded stays false —
                        // the queue never actually shifted, so nextNext
                        // (computed from the pre-failure queue) would be
                        // wrong to commit as the new background.
                        console.error(
                            '[useFeedTransition] Failed to advance the feed queue',
                            error,
                        );
                    }

                    // Always restore bg opacity, even on failure — otherwise
                    // the background layer is left invisible until the user
                    // manually retries.
                    gsap.set(bg, { opacity: 1 });
                },
                undefined,
                0.3,
            )
            .fromTo(
                content,
                { scale: inScale, filter: `blur(${blurAmount})`, opacity: 0 },
                {
                    scale: 1,
                    filter: 'blur(0px)',
                    opacity: 1,
                    duration: 0.3,
                    ease: 'power2.out',
                },
                0.3,
            );
    };

    return {
        bgRef,
        contentRef,
        nextBackground,
        carouselProgress,
        handleAdvance,
        handleCarouselProgress,
        resetCarouselProgress,
    };
}
