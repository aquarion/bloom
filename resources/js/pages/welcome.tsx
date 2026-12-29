import { Head, Link } from '@inertiajs/react';
import { gsap } from 'gsap';
import { useRef, useState } from 'react';
import { flushSync } from 'react-dom';
import AppLogoIcon from '@/components/app-logo-icon';
import { Attribution } from '@/components/feed/Attribution';
import { PostBackground } from '@/components/feed/PostBackground';
import { PostContent } from '@/components/feed/PostContent';
import { ProgressBar } from '@/components/feed/ProgressBar';
import { SourceBadge } from '@/components/feed/SourceBadge';
import { useAutoAdvance } from '@/hooks/useAutoAdvance';
import { CwStateProvider } from '@/hooks/useCwState';
import { usePrefersReducedMotion } from '@/hooks/usePrefersReducedMotion';
import { useWelcomeQueue } from '@/hooks/useWelcomeQueue';
import { trackEvent } from '@/lib/matomo';
import { login, register } from '@/routes';
import { show as docsShow } from '@/routes/docs';
import type { Post } from '@/types/post';

export default function Welcome(props: {
    initialPosts: Post[];
    canRegister?: boolean;
}) {
    return (
        <CwStateProvider>
            <WelcomeView {...props} />
        </CwStateProvider>
    );
}

function WelcomeView({
    initialPosts,
    canRegister = true,
}: {
    initialPosts: Post[];
    canRegister?: boolean;
}) {
    const { current, advance, queue } = useWelcomeQueue(initialPosts);
    const reduceMotion = usePrefersReducedMotion();
    const [readyForPostId, setReadyForPostId] = useState<string | null>(null);
    const animationReady = readyForPostId === current?.id;
    const [carouselProgress, setCarouselProgress] = useState({
        activeIndex: 0,
        elapsed: 0,
    });
    const bgRef = useRef<HTMLDivElement>(null);
    const contentRef = useRef<HTMLDivElement>(null);
    const transitionEndRef = useRef(0);
    const [nextBackground, setNextBackground] = useState<Post | null>(
        () => initialPosts[1] ?? initialPosts[0] ?? null,
    );

    const handleAdvance = () => {
        const bg = bgRef.current;
        const content = contentRef.current;

        if (!bg || !content || Date.now() < transitionEndRef.current) {
            return;
        }

        // advance() shifts queue[0] → current and rotates the old current to the end.
        // queue[1] is therefore the post that will follow next; fall back to queue[0] or
        // current when the queue is short (single-post case).
        // Capture now (before the queue changes) to update the bottom layer in onComplete.
        const nextNext: Post | null = queue[1] ?? queue[0] ?? current;

        transitionEndRef.current = Date.now() + 700;

        // Track whether advance() completed so onComplete doesn't update the
        // bottom layer if flushSync threw (GSAP swallows callback exceptions).
        let advanceSucceeded = false;

        // Reduced motion leaves only the opacity fade between posts.
        const outScale = reduceMotion ? 1 : 1.3;
        const inScale = reduceMotion ? 1 : 0.7;
        const blur = reduceMotion ? 'blur(0px)' : 'blur(8px)';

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
                    filter: blur,
                    opacity: 0,
                    duration: 0.3,
                    ease: 'power2.in',
                },
                0,
            )
            .call(
                () => {
                    flushSync(() => {
                        advance();
                        setCarouselProgress({ activeIndex: 0, elapsed: 0 });
                    });
                    advanceSucceeded = true;
                    gsap.set(bg, { opacity: 1 });
                },
                undefined,
                0.3,
            )
            .fromTo(
                content,
                { scale: inScale, filter: blur, opacity: 0 },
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

    const { progress } = useAutoAdvance({
        duration: 8000,
        paused: !animationReady,
        onAdvance: handleAdvance,
    });

    if (!current) {
        return (
            <div className="flex h-screen items-center justify-center bg-black text-white">
                <p className="text-sm opacity-50">No posts available.</p>
            </div>
        );
    }

    return (
        <>
            <Head title="Social media without the scroll" />
            <div
                className="relative h-screen w-screen overflow-hidden bg-black"
                data-reduce-motion={reduceMotion || undefined}
            >
                {/* Background layer */}
                <div className="absolute inset-0 z-0">
                    <PostBackground
                        post={nextBackground ?? current}
                        reduceMotion={reduceMotion}
                    />
                    <div ref={bgRef} className="absolute inset-0 bg-black">
                        <PostBackground
                            post={current}
                            reduceMotion={reduceMotion}
                        />
                    </div>
                </div>

                {/* Content layer: kept clear of the CTA above and attribution below, with images,
                    captions and hashtags capped so a photo, its caption and a link card fit in what's left. */}
                <div
                    ref={contentRef}
                    className="absolute inset-x-0 top-52 bottom-48 z-10 [--post-image-max-height:max(8rem,calc(100vh-38rem))] **:data-[slot=post-caption]:line-clamp-3 **:data-[slot=post-hashtags]:max-h-5 **:data-[slot=post-hashtags]:overflow-hidden lg:bottom-36 lg:[--post-image-max-height:max(10rem,calc(100vh-36rem))]"
                >
                    {/* Keyed so an image post doesn't inherit the previous one's carousel position.
                        Image posts time themselves (one turn per image) and advance directly. */}
                    <PostContent
                        key={current.id}
                        post={current}
                        reduceMotion={reduceMotion}
                        onReady={() => setReadyForPostId(current.id)}
                        onAdvance={handleAdvance}
                        onProgress={(activeIndex, elapsed) =>
                            setCarouselProgress({ activeIndex, elapsed })
                        }
                    />
                </div>

                {/* Chrome layer */}
                <div className="pointer-events-none absolute inset-0 z-20 flex flex-col">
                    {/* Top: Bloom CTA centred over a gradient for contrast */}
                    <div className="bg-linear-to-b from-black/70 to-transparent">
                        <div className="pointer-events-auto mx-auto flex max-w-xs flex-col items-center gap-3 px-6 pt-10 pb-8">
                            <div className="flex items-center gap-2">
                                <AppLogoIcon
                                    className="size-5"
                                    aria-hidden="true"
                                />
                                <span className="text-xs font-semibold tracking-widest text-white/60 uppercase">
                                    Bloom
                                </span>
                            </div>
                            <p className="text-center text-xl leading-tight font-semibold text-white">
                                Social media.
                                <br />
                                Without the scroll.
                            </p>
                            <p className="text-center text-xs text-white/50">
                                Full-screen · Mastodon &amp; Bluesky · No
                                algorithm
                            </p>
                            <div className="mt-1 flex w-full gap-3">
                                {canRegister && (
                                    <Link
                                        href={register()}
                                        className="flex-1 rounded-lg bg-white py-2.5 text-center text-sm font-semibold text-black hover:bg-white/90"
                                        onClick={() =>
                                            trackEvent(
                                                'welcome',
                                                'signup-click',
                                            )
                                        }
                                    >
                                        Sign up
                                    </Link>
                                )}
                                <Link
                                    href={login()}
                                    className="flex-1 rounded-lg border border-white/20 bg-white/10 py-2.5 text-center text-sm font-medium text-white/80 hover:bg-white/15"
                                >
                                    Log in
                                </Link>
                            </div>
                        </div>
                    </div>

                    <div className="flex-1" />

                    {/* Bottom: attribution + source badge */}
                    <div className="pointer-events-auto flex flex-wrap items-center gap-2 px-4 pt-2 pb-4 md:flex-nowrap">
                        <Attribution post={current} />
                        <div className="ml-auto shrink-0">
                            <SourceBadge post={current} />
                        </div>
                    </div>

                    {current.feed_name && (
                        <p className="px-4 pb-2 text-center text-xs text-balance text-white/70">
                            Public posts from {current.feed_name}. Views are the
                            authors’ own, not necessarily Bloom’s or{' '}
                            {current.feed_name}’s.
                        </p>
                    )}

                    <p className="pointer-events-auto px-4 pb-2 text-center text-xs text-balance text-white/70">
                        Bloom is a product of{' '}
                        <a
                            href="https://istic.co"
                            className="underline hover:text-white"
                        >
                            Istic co
                        </a>
                        , and basic access will remain free, with possible
                        premium subscription features in the future.
                    </p>

                    <div className="pointer-events-auto flex justify-center gap-4 pb-2 text-xs text-white/40">
                        <Link
                            href={docsShow('privacy')}
                            className="hover:text-white/60"
                        >
                            Privacy Policy
                        </Link>
                        <Link
                            href={docsShow('cookies')}
                            className="hover:text-white/60"
                        >
                            Cookie Policy
                        </Link>
                    </div>
                    {current.media.length > 0 ? (
                        <ProgressBar
                            segments={{
                                count: current.media.length,
                                ...carouselProgress,
                            }}
                        />
                    ) : (
                        <ProgressBar progress={progress} />
                    )}
                </div>
            </div>
        </>
    );
}
