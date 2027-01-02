import { Link } from '@inertiajs/react';
import { useLayoutEffect, useRef, useState } from 'react';
import FeedSettingsController from '@/actions/App/Http/Controllers/Settings/FeedSettingsController';
import { useCwState } from '@/hooks/useCwState';
import { useOneTimeTip } from '@/hooks/useOneTimeTip';
import { postCwLike, shouldShowCwOverlay } from '@/lib/cw';
import { postDisplayColors } from '@/lib/post-colors';
import type { Post } from '@/types/post';
import type { ContentBehavior } from '@/types/preferences';
import { AuthorChip } from './AuthorChip';
import { HelpBubble } from './HelpBubble';
import { PostAnimator } from './PostAnimator';
import { ThreadPost } from './ThreadPost';

function CwOverlay({
    cwText,
    onReveal,
    onRevealAlways,
    isAuthorLevel,
    labelSource,
    authorName,
    authorHandle,
    authorAvatar,
    authorEmojis,
}: {
    cwText: string;
    onReveal: () => void;
    onRevealAlways: () => void;
    isAuthorLevel: boolean;
    labelSource: 'self' | 'external';
    authorName: string;
    authorHandle: string;
    authorAvatar: string;
    authorEmojis: Record<string, string>;
}) {
    return (
        <div className="absolute inset-0 z-30 flex flex-col items-center justify-center bg-black/80 px-8 text-center text-white">
            {isAuthorLevel ? (
                <>
                    <p className="mb-3 max-w-sm text-base">This author</p>
                    <div className="mb-3 w-full max-w-xs">
                        <AuthorChip
                            name={authorName}
                            account={authorHandle}
                            avatar={authorAvatar}
                            emojis={authorEmojis}
                        />
                    </div>
                    <p className="mb-1 max-w-sm text-base">
                        {labelSource === 'self'
                            ? `marks their posts as ${cwText.toLowerCase()}`
                            : `has been labelled as posting ${cwText.toLowerCase()}`}
                    </p>
                    <p className="mb-4 max-w-sm text-sm text-white/60">
                        Revealing will show this author now and remember your
                        choice for next time
                    </p>
                </>
            ) : (
                <p className="mb-4 max-w-sm text-base">
                    {labelSource === 'self'
                        ? `The author marked this post as ${cwText.toLowerCase()}`
                        : `This post has been labelled as ${cwText.toLowerCase()}`}
                </p>
            )}
            <div className="flex items-center gap-2">
                <button
                    type="button"
                    onClick={onReveal}
                    className="rounded-full bg-white/20 px-4 py-1.5 text-sm hover:bg-white/30"
                >
                    {isAuthorLevel ? 'Show author' : 'Show anyway'}
                </button>
                {!isAuthorLevel && (
                    <button
                        type="button"
                        onClick={onRevealAlways}
                        className="rounded-full bg-white/10 px-4 py-1.5 text-sm hover:bg-white/30"
                    >
                        Always
                    </button>
                )}
            </div>
        </div>
    );
}

export function PostContent({
    post,
    onReady,
    onShown,
    onAdvance,
    onProgress,
    cwBehavior = 'show',
    sensitiveMediaBehavior = 'show',
    paused = false,
    reduceMotion = false,
}: {
    post: Post;
    // Starts the caller's timer for this post, so posts that time themselves
    // (media and threads) never call it.
    onReady?: () => void;
    // Every kind of post calls this once there is something to look at.
    onShown?: () => void;
    onAdvance?: () => void;
    onProgress?: (index: number, elapsed: number) => void;
    cwBehavior?: ContentBehavior;
    sensitiveMediaBehavior?: ContentBehavior;
    paused?: boolean;
    reduceMotion?: boolean;
}) {
    const colors = postDisplayColors(post);
    const [mediaRevealed, setMediaRevealed] = useState(false);
    const { isRevealed, reveal, revealAlways } = useCwState();
    const {
        visible: showCwSettingsTip,
        trigger: triggerCwSettingsTip,
        dismiss: dismissCwSettingsTip,
    } = useOneTimeTip('cw-settings');

    const cwText = post.cw_text;
    const isAuthorLevel = post.cw_is_author_level;
    const showCwOverlay = shouldShowCwOverlay(
        postCwLike(post),
        cwBehavior,
        sensitiveMediaBehavior,
        isRevealed,
    );

    const onReadyRef = useRef(onReady);
    const onShownRef = useRef(onShown);
    const blurMedia =
        post.sensitive_media &&
        sensitiveMediaBehavior === 'blur' &&
        !mediaRevealed;

    useLayoutEffect(() => {
        onReadyRef.current = onReady;
        onShownRef.current = onShown;
    });

    const handleReady = () => {
        onReadyRef.current?.();
        onShownRef.current?.();
    };

    const revealCw = () => {
        reveal(postCwLike(post));
        triggerCwSettingsTip();
    };

    const revealCwAlways = () => {
        revealAlways(postCwLike(post));
        triggerCwSettingsTip();
    };

    if (post.thread) {
        return (
            <ThreadPost
                thread={post.thread}
                duration={8000}
                onShown={onShown}
                paused={paused}
                onAdvance={onAdvance}
                onProgress={onProgress}
                cwBehavior={cwBehavior}
                sensitiveMediaBehavior={sensitiveMediaBehavior}
                reduceMotion={reduceMotion}
            />
        );
    }

    return (
        <div className="relative flex h-full w-full items-center justify-center">
            <div className={`h-full w-full ${showCwOverlay ? 'blur-xl' : ''}`}>
                <PostAnimator
                    post={post}
                    colors={colors}
                    onReady={handleReady}
                    onShown={onShown}
                    onAdvance={onAdvance}
                    onProgress={onProgress}
                    blurMedia={blurMedia}
                    onRevealMedia={() => setMediaRevealed(true)}
                    paused={paused}
                    cwBehavior={cwBehavior}
                    reduceMotion={reduceMotion}
                />
            </div>
            {showCwOverlay && cwText !== null && (
                <CwOverlay
                    cwText={cwText}
                    onReveal={revealCw}
                    onRevealAlways={revealCwAlways}
                    isAuthorLevel={isAuthorLevel}
                    labelSource={post.cw_label_source ?? 'self'}
                    authorName={post.author_name}
                    authorHandle={post.author_handle}
                    authorAvatar={post.author_avatar}
                    authorEmojis={post.emojis}
                />
            )}
            <div className="absolute inset-x-6 bottom-28 z-30 flex justify-center">
                <HelpBubble
                    open={showCwSettingsTip}
                    onDismiss={dismissCwSettingsTip}
                >
                    You can manage what content is hidden in your{' '}
                    <Link
                        href={FeedSettingsController.edit()}
                        className="underline"
                    >
                        Bloom Settings
                    </Link>
                </HelpBubble>
            </div>
        </div>
    );
}
