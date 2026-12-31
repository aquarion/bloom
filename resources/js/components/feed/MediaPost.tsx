import { Quote, Reply } from 'lucide-react';
import { useLayoutEffect, useRef } from 'react';
import { postLevelCwLabel } from '@/lib/cw';
import { EmojiText } from '@/lib/emoji-text';
import type { Post } from '@/types/post';
import type { ContentBehavior } from '@/types/preferences';
import { ContextPanel } from './ContextPanel';
import { CwTag } from './CwTag';
import { HashtagPills } from './HashtagPills';
import { ImageCarousel } from './ImageCarousel';
import { LinkCard } from './LinkCard';
import { PollResults } from './PollResults';

export function MediaPost({
    post,
    paused = false,
    blurMedia = false,
    onRevealMedia,
    onProgress,
    onAdvance,
    onReady,
    onShown,
    cwBehavior = 'show',
}: {
    post: Post;
    paused?: boolean;
    blurMedia?: boolean;
    onRevealMedia?: () => void;
    onProgress?: (index: number, elapsed: number) => void;
    onAdvance?: () => void;
    onReady?: () => void;
    onShown?: () => void;
    cwBehavior?: ContentBehavior;
}) {
    const onReadyRef = useRef(onReady);
    const onAdvanceRef = useRef(onAdvance);

    useLayoutEffect(() => {
        onReadyRef.current = onReady;
        onAdvanceRef.current = onAdvance;
    });

    const mainCwLabel = postLevelCwLabel(post);

    return (
        <div className="flex h-full w-full items-center justify-center p-6">
            <div className="relative flex w-full max-w-xl flex-col overflow-hidden rounded-2xl border border-white/10 bg-black/50 backdrop-blur-sm">
                {mainCwLabel && (
                    <CwTag
                        label={mainCwLabel}
                        className="absolute top-2 right-2 z-10"
                    />
                )}
                <ImageCarousel
                    media={post.media}
                    duration={8000}
                    paused={paused}
                    blurMedia={blurMedia}
                    onRevealMedia={onRevealMedia ?? (() => {})}
                    onComplete={() =>
                        (onAdvanceRef.current ?? onReadyRef.current)?.()
                    }
                    onProgress={onProgress}
                    onShown={onShown}
                />
                {(post.body || post.hashtags.length > 0) && (
                    <div className="flex shrink-0 flex-col gap-2 border-t border-white/10 px-4 py-3 text-sm leading-snug text-white/80">
                        {post.body && (
                            <div data-slot="post-caption">
                                <EmojiText
                                    text={post.body}
                                    emojis={post.emojis}
                                />
                            </div>
                        )}
                        {post.hashtags.length > 0 && (
                            <div
                                data-slot="post-hashtags"
                                className="flex flex-wrap gap-1"
                            >
                                <HashtagPills hashtags={post.hashtags} />
                            </div>
                        )}
                    </div>
                )}
                {post.poll && (
                    <div className="shrink-0 border-t border-white/10 px-4 py-3">
                        <PollResults
                            poll={post.poll}
                            originalUrl={post.original_url}
                        />
                    </div>
                )}
                {(post.reply_to || post.quoted_post || post.link_url) && (
                    <div className="flex shrink-0 flex-col gap-2 border-t border-white/10 px-4 py-3">
                        {post.reply_to && (
                            <ContextPanel
                                icon={<Reply className="size-3.5" />}
                                cwBehavior={cwBehavior}
                                fullWidth
                                {...post.reply_to}
                            />
                        )}
                        {post.quoted_post && (
                            <ContextPanel
                                icon={<Quote className="size-3.5" />}
                                cwBehavior={cwBehavior}
                                fullWidth
                                {...post.quoted_post}
                            />
                        )}
                        {post.link_url && (
                            <LinkCard
                                key={post.link_url}
                                url={post.link_url}
                                title={post.link_title}
                                description={post.link_description}
                                image={post.link_image}
                                fullWidth
                                favicon={post.link_favicon}
                                youtubeId={post.link_youtube_id}
                            />
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}
