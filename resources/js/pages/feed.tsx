import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { AccountFailureBanner } from '@/components/feed/AccountFailureBanner';
import { BloomSpinner } from '@/components/feed/BloomSpinner';
import { CaughtUpBadge } from '@/components/feed/CaughtUpBadge';
import { EmptyFeed } from '@/components/feed/EmptyFeed';
import { FeedChrome } from '@/components/feed/FeedChrome';
import { FeedModeTip } from '@/components/feed/FeedModeTip';
import { PostBackground } from '@/components/feed/PostBackground';
import { PostContent } from '@/components/feed/PostContent';
import { CwStateProvider } from '@/hooks/useCwState';
import { useFeedPlayback } from '@/hooks/useFeedPlayback';
import { useFeedQueue } from '@/hooks/useFeedQueue';
import type { FeedQueue } from '@/hooks/useFeedQueue';
import { useKeyboardShortcuts } from '@/hooks/useKeyboardShortcuts';
import { usePrefersReducedMotion } from '@/hooks/usePrefersReducedMotion';
import { useSequentialQueue } from '@/hooks/useSequentialQueue';
import { useWakeLock } from '@/hooks/useWakeLock';
import { registerFeedDebug, setupDebugWindow } from '@/lib/debug';
import { openPost, openPostLink } from '@/lib/openPost';
import { cn } from '@/lib/utils';
import type { FeedMode } from '@/types/feed';
import type { CwCategory } from '@/types/post';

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
        lastMode: FeedMode | null;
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
            <FeedModeTip
                key={props.mode}
                mode={props.mode}
                savedMode={props.lastMode}
            />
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
        queue,
        canGoBack,
        loadedAccounts,
        totalAccounts,
        failedAccounts,
    } = feedQueue;
    const isSequential = mode === 'sequential';
    const deviceReducesMotion = usePrefersReducedMotion();
    const reduceMotion = reduceMotionPreference ?? deviceReducesMotion;
    const [showHelp, setShowHelp] = useState(false);
    const [panelOpen, setPanelOpen] = useState(false);

    const {
        isSupported: wakeLockSupported,
        isActive: wakeLockActive,
        toggle: toggleWakeLock,
    } = useWakeLock();
    const {
        bgRef,
        contentRef,
        nextBackground,
        carouselProgress,
        handleCarouselProgress,
        handleAdvance,
        handleGoBack,
        handleSelectPost,
        paused,
        togglePause,
        progress,
        caughtUp,
        markReady,
        markShown,
        initialLoadComplete,
    } = useFeedPlayback({
        feedQueue,
        waitsForPosts: isSequential,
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

    const togglePanel = () => setPanelOpen((o) => !o);
    const toggleHelp = () => setShowHelp((s) => !s);
    const closeHelp = () => setShowHelp(false);
    const closePanel = () => setPanelOpen(false);
    const handleEscape = () => {
        closePanel();
        closeHelp();
    };

    useKeyboardShortcuts({
        j: handleAdvance,
        k: handleGoBack,
        ' ': togglePause,
        o: () => openPost(current),
        l: () => openPostLink(current),
        '?': toggleHelp,
        h: togglePanel,
        Escape: handleEscape,
    });

    const title = isSequential ? 'Keep up' : 'Loop recent';

    if (!current) {
        return (
            <>
                <Head title={title} />
                <EmptyFeed
                    waitsForPosts={isSequential}
                    loadedAccounts={loadedAccounts}
                    totalAccounts={totalAccounts}
                    failedAccounts={failedAccounts}
                    panelOpen={panelOpen}
                    onTogglePanel={togglePanel}
                    onPanelOpenChange={setPanelOpen}
                />
            </>
        );
    }

    // nextBackground is captured as the last transition starts, so in sequential
    // mode it's out of date whenever a post has arrived at the end since then.
    const backgroundBehind = isSequential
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
                        onReady={() => markReady(current.id)}
                        onShown={markShown}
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
                    progress={progress}
                    showHelp={showHelp}
                    cwBehavior={cwBehavior}
                    badge={
                        caughtUp && (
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
