import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Attribution } from '@/components/feed/Attribution';
import { PostBackground } from '@/components/feed/PostBackground';
import { PostContent } from '@/components/feed/PostContent';
import { ProgressBar } from '@/components/feed/ProgressBar';
import { SourceBadge } from '@/components/feed/SourceBadge';
import { useReduceMotion } from '@/hooks/use-reduce-motion';
import { useAutoAdvance } from '@/hooks/useAutoAdvance';
import { CwStateProvider } from '@/hooks/useCwState';
import { useFeedTransition } from '@/hooks/useFeedTransition';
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
    const [readyForPostId, setReadyForPostId] = useState<string | null>(null);
    const animationReady = readyForPostId === current?.id;
    const reduceMotion = useReduceMotion('system');
    const { bgRef, contentRef, nextBackground, handleAdvance } =
        useFeedTransition({
            current,
            queue,
            advance,
            initialPosts,
            reduceMotion,
        });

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

                {/* Content layer */}
                <div ref={contentRef} className="absolute inset-0 z-10">
                    <PostContent
                        post={current}
                        onReady={() => setReadyForPostId(current.id)}
                        reduceMotion={reduceMotion}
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
                    <div className="pointer-events-auto flex items-center gap-2 px-4 pt-2 pb-6">
                        <Attribution post={current} />
                        <div className="ml-auto shrink-0">
                            <SourceBadge post={current} />
                        </div>
                    </div>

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
                    <ProgressBar progress={progress} />
                </div>
            </div>
        </>
    );
}
