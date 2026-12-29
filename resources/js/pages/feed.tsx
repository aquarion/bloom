import { Head } from '@inertiajs/react';
import { useEffect, useEffectEvent, useState } from 'react';
import { BloomSpinner } from '@/components/feed/BloomSpinner';
import { CaughtUpBadge } from '@/components/feed/CaughtUpBadge';
import { CaughtUpScreen } from '@/components/feed/CaughtUpScreen';
import { FeedChrome } from '@/components/feed/FeedChrome';
import { PostBackground } from '@/components/feed/PostBackground';
import { PostContent } from '@/components/feed/PostContent';
import { useAutoAdvance } from '@/hooks/useAutoAdvance';
import { CwStateProvider } from '@/hooks/useCwState';
import { useFeedQueue } from '@/hooks/useFeedQueue';
import type { FeedQueue } from '@/hooks/useFeedQueue';
import { useFeedTransition } from '@/hooks/useFeedTransition';
import { useKeyboardShortcuts } from '@/hooks/useKeyboardShortcuts';
import { usePrefersReducedMotion } from '@/hooks/usePrefersReducedMotion';
import { useSequentialQueue } from '@/hooks/useSequentialQueue';
import { useWakeLock } from '@/hooks/useWakeLock';
import { registerFeedDebug, setupDebugWindow } from '@/lib/debug';
import { cn } from '@/lib/utils';
import type { CwCategory } from '@/types/post';

function extractFirstLink(html: string): string | null {
    const match = html.match(/href="([^"]+)"/);

    return match?.[1] ?? null;
}

function AccountFailureBanner({ failedAccounts }: { failedAccounts: number }) {
    if (failedAccounts === 0) {
        return null;
    }

    return (
        <div className="absolute top-4 left-1/2 z-30 -translate-x-1/2 rounded-full bg-black/70 px-3 py-1 text-xs whitespace-nowrap text-white/70">
            Couldn&apos;t load {failedAccounts} account
            {failedAccounts > 1 ? 's' : ''} — retrying…
        </div>
    );
}

type FeedMode = 'standard' | 'sequential';

type FeedViewProps = {
    mode: FeedMode;
    accounts: { id: number }[];
    feedBufferSize: number;
    debugEnabled: boolean;
    cwBehavior: 'skip' | 'blur' | 'show';
    sensitiveMediaBehavior: 'skip' | 'blur' | 'show';
    reduceMotion: boolean | null;
};

export default function Feed(
    props: FeedViewProps & {
        cwAuthorWhitelist: string[];
        cwLabelWhitelist: CwCategory[];
    },
) {
    // Each mode has its own queue hook, and hooks can't be chosen at render
    // time, so the choice is between components instead.
    const ModeFeed =
        props.mode === 'sequential' ? SequentialFeed : StandardFeed;

    return (
        <CwStateProvider
            initialAuthorWhitelist={props.cwAuthorWhitelist}
            initialLabelWhitelist={props.cwLabelWhitelist}
        >
            <ModeFeed {...props} />
        </CwStateProvider>
    );
}

function StandardFeed(props: FeedViewProps) {
    const feedQueue = useFeedQueue({
        accounts: props.accounts,
        cwBehavior: props.cwBehavior,
        sensitiveMediaBehavior: props.sensitiveMediaBehavior,
        bufferSize: props.feedBufferSize,
    });

    return <FeedView {...props} feedQueue={feedQueue} />;
}

function SequentialFeed(props: FeedViewProps) {
    const feedQueue = useSequentialQueue({
        accounts: props.accounts,
        cwBehavior: props.cwBehavior,
        sensitiveMediaBehavior: props.sensitiveMediaBehavior,
        bufferSize: props.feedBufferSize,
    });

    return <FeedView {...props} feedQueue={feedQueue} />;
}

function FeedView({
    mode,
    feedQueue,
    debugEnabled,
    cwBehavior,
    sensitiveMediaBehavior,
    reduceMotion: reduceMotionPreference,
}: FeedViewProps & { feedQueue: FeedQueue }) {
    const {
        current,
        advance,
        queue,
        goBack,
        skipTo,
        canGoBack,
        loadedAccounts,
        totalAccounts,
        failedAccounts,
    } = feedQueue;
    const deviceReducesMotion = usePrefersReducedMotion();
    const reduceMotion = reduceMotionPreference ?? deviceReducesMotion;
    const [paused, setPaused] = useState(false);
    const [showHelp, setShowHelp] = useState(false);
    const [panelOpen, setPanelOpen] = useState(false);

    const {
        isSupported: wakeLockSupported,
        isActive: wakeLockActive,
        toggle: toggleWakeLock,
    } = useWakeLock();
    const [readyForPostId, setReadyForPostId] = useState<string | null>(null);
    const animationReady = readyForPostId === current?.id;
    // Sequential mode keeps the last post up once it has played, until another
    // arrives. `finished` is about the post on screen; `reachedEnd` is for good.
    const [finished, setFinished] = useState(false);
    const [reachedEnd, setReachedEnd] = useState(false);
    // Neither of these is ever reset, so this stays true for good once the
    // first post has loaded. Media posts and threads never report being ready,
    // so without reachedEnd the overlay could cover the last post forever.
    const initialLoadComplete = readyForPostId !== null || reachedEnd;

    const handleAdvanced = () => {
        advance();
        setFinished(false);
    };

    const handleEnd = () => {
        setFinished(true);
        setReachedEnd(true);
    };

    const {
        bgRef,
        contentRef,
        nextBackground,
        carouselProgress,
        handleAdvance,
        handleCarouselProgress,
        resetCarouselProgress,
        // Posts now always arrive asynchronously (one fetch per account), so
        // there's never a synchronously-available post to seed nextBackground
        // with here — it falls back to `current` via `nextBackground ?? current`
        // below until the first transition's onComplete populates it for real.
    } = useFeedTransition({
        current,
        queue,
        advance: handleAdvanced,
        onEnd: mode === 'sequential' ? handleEnd : undefined,
        initialPosts: [],
        reduceMotion,
    });

    useEffect(() => {
        if (debugEnabled) {
            (window as Window & { __APP_DEBUG?: boolean }).__APP_DEBUG = true;
            setupDebugWindow();
        }
    }, [debugEnabled]);

    useEffect(() => {
        registerFeedDebug({
            current,
            queue,
            cursor: failedAccounts > 0 ? `${failedAccounts} failed` : null,
        });
    }, [current, queue, failedAccounts]);

    const hasNext = queue.length > 0;
    const playArrival = useEffectEvent(handleAdvance);

    useEffect(() => {
        if (finished && hasNext && !paused) {
            playArrival();
        }
    }, [finished, hasNext, paused]);

    // Nothing is on screen to pause until the first post arrives, and pausing
    // then would leave it sitting there unplayed.
    const nothingToPause = mode === 'sequential' && !current;

    const handleGoBack = () => {
        if (nothingToPause) {
            return;
        }

        goBack();
        setFinished(finished && !canGoBack);
        resetCarouselProgress();
        setPaused(true);
    };

    const handleSelectPost = (postId: string) => {
        if (postId === current?.id) {
            return;
        }

        skipTo(postId);
        handleAdvance();
    };

    const openPost = () => {
        if (current) {
            window.open(current.original_url, '_blank', 'noopener,noreferrer');
        }
    };

    const openLink = () => {
        if (!current) {
            return;
        }

        const url = current.link_url ?? extractFirstLink(current.body);

        if (url) {
            window.open(url, '_blank', 'noopener,noreferrer');
        }
    };

    const togglePause = () => {
        if (!nothingToPause) {
            setPaused((p) => !p);
        }
    };
    const togglePanel = () => setPanelOpen((o) => !o);
    const toggleHelp = () => setShowHelp((s) => !s);
    const closeHelp = () => setShowHelp(false);
    const closePanel = () => setPanelOpen(false);
    const handleEscape = () => {
        closePanel();
        closeHelp();
    };

    const { progress } = useAutoAdvance({
        duration: 8000,
        paused: paused || !animationReady || finished,
        onAdvance: handleAdvance,
    });

    useKeyboardShortcuts({
        j: handleAdvance,
        k: handleGoBack,
        ' ': togglePause,
        o: openPost,
        l: openLink,
        '?': toggleHelp,
        h: togglePanel,
        Escape: handleEscape,
    });

    const title = mode === 'sequential' ? 'Sequential feed' : 'Feed';

    if (!current) {
        // Still waiting on one or more accounts' initial fetch — show real
        // progress rather than an indefinite spinner. Once every account has
        // reported in with nothing to show, this is a genuinely empty feed.
        if (totalAccounts > 0 && loadedAccounts < totalAccounts) {
            return (
                <div className="relative flex h-screen w-screen flex-col items-center justify-center gap-4 bg-black text-white">
                    <AccountFailureBanner failedAccounts={failedAccounts} />
                    <BloomSpinner className="size-8 text-white/70" />
                    <p className="text-sm opacity-50">
                        Loading posts… ({loadedAccounts} of {totalAccounts})
                    </p>
                </div>
            );
        }

        if (mode === 'sequential' && totalAccounts > 0) {
            return (
                <>
                    <Head title={title} />
                    <div className="relative flex h-screen w-screen items-center justify-center bg-black text-white">
                        <AccountFailureBanner failedAccounts={failedAccounts} />
                        <CaughtUpScreen
                            unreachable={failedAccounts === totalAccounts}
                            panelOpen={panelOpen}
                            onTogglePanel={togglePanel}
                            onPanelOpenChange={setPanelOpen}
                        />
                    </div>
                </>
            );
        }

        return (
            <div className="relative flex h-screen items-center justify-center bg-black text-white">
                <AccountFailureBanner failedAccounts={failedAccounts} />
                <p className="text-sm opacity-50">
                    No posts — connect an account in Settings.
                </p>
            </div>
        );
    }

    // nextBackground is captured as the last transition starts, so in sequential
    // mode it's out of date whenever a post has arrived at the end since then.
    const backgroundBehind =
        mode === 'sequential'
            ? (queue[0] ?? current)
            : (nextBackground ?? current);

    return (
        <>
            <Head title={title} />
            <div
                className="relative h-screen w-screen overflow-hidden bg-black"
                data-reduce-motion={reduceMotion || undefined}
            >
                <AccountFailureBanner failedAccounts={failedAccounts} />
                {/* Background layer: bottom slot pre-renders next post's background */}
                <div className="absolute inset-0 z-0">
                    <PostBackground
                        post={backgroundBehind}
                        reduceMotion={reduceMotion}
                    />
                    <div ref={bgRef} className="absolute inset-0 bg-black">
                        <PostBackground
                            post={current}
                            reduceMotion={reduceMotion}
                        />
                    </div>
                </div>

                {/* Content layer: zoom/blur transition */}
                <div ref={contentRef} className="absolute inset-0 z-10">
                    <PostContent
                        key={current.id}
                        post={current}
                        onReady={() => setReadyForPostId(current.id)}
                        onAdvance={handleAdvance}
                        onProgress={
                            current.media.length > 0 || current.thread
                                ? handleCarouselProgress
                                : undefined
                        }
                        cwBehavior={cwBehavior}
                        sensitiveMediaBehavior={sensitiveMediaBehavior}
                        paused={paused}
                        reduceMotion={reduceMotion}
                    />
                </div>

                {/* Chrome layer: never transitions */}
                <FeedChrome
                    current={current}
                    queue={queue}
                    debugEnabled={debugEnabled}
                    panelOpen={panelOpen}
                    onTogglePanel={togglePanel}
                    onPanelOpenChange={setPanelOpen}
                    wakeLockSupported={wakeLockSupported}
                    wakeLockActive={wakeLockActive}
                    onToggleWakeLock={toggleWakeLock}
                    canGoBack={canGoBack}
                    onGoBack={handleGoBack}
                    paused={paused}
                    onTogglePause={togglePause}
                    onAdvance={handleAdvance}
                    onSelectPost={handleSelectPost}
                    carouselProgress={carouselProgress}
                    progress={finished ? 0 : progress}
                    showHelp={showHelp}
                    cwBehavior={cwBehavior}
                    badge={
                        finished &&
                        !hasNext && (
                            <CaughtUpBadge
                                unreachable={failedAccounts === totalAccounts}
                            />
                        )
                    }
                />

                {/* Loading overlay: covers the first post's load, then fades out for good */}
                <div
                    data-testid="initial-load-overlay"
                    aria-hidden={initialLoadComplete}
                    className={cn(
                        'absolute inset-0 z-20 flex items-center justify-center bg-black transition-opacity duration-300',
                        initialLoadComplete
                            ? 'pointer-events-none opacity-0'
                            : 'pointer-events-auto opacity-100',
                    )}
                >
                    <BloomSpinner className="size-8 text-white/70" />
                </div>
            </div>
        </>
    );
}
