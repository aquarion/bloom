import { useGSAP } from '@gsap/react';
import { gsap } from 'gsap';
import { Quote, Reply } from 'lucide-react';
import { useLayoutEffect, useRef } from 'react';
import { postLevelCwLabel } from '@/lib/cw';
import type { Post } from '@/types/post';
import type { ContentBehavior } from '@/types/preferences';
import { ContextPanel } from './ContextPanel';
import { CwTag } from './CwTag';
import { HashtagPills } from './HashtagPills';
import { LinkCard } from './LinkCard';
import { PollResults } from './PollResults';

export function PanelsOnlyPost({
    post,
    onReady,
    cwBehavior = 'show',
    reduceMotion = false,
}: {
    post: Post;
    onReady?: () => void;
    cwBehavior?: ContentBehavior;
    reduceMotion?: boolean;
}) {
    const panelsRef = useRef<HTMLDivElement>(null);
    const onReadyRef = useRef(onReady);

    useLayoutEffect(() => {
        onReadyRef.current = onReady;
    });

    // Fade panels in — this component only mounts for no-body, no-media
    // posts that have panels, so no further guarding is needed here.
    useGSAP(() => {
        if (!panelsRef.current) {
            onReadyRef.current?.();

            return;
        }

        const tween = gsap.fromTo(
            panelsRef.current,
            { opacity: 0, y: reduceMotion ? 0 : -8 },
            {
                opacity: 1,
                y: 0,
                duration: 0.4,
                ease: 'power2.out',
                onComplete: () => onReadyRef.current?.(),
            },
        );

        return () => tween.kill();
    }, [post.id, reduceMotion]);

    const mainCwLabel = postLevelCwLabel(post);

    return (
        <div className="flex h-full w-full items-center justify-center p-8">
            <div ref={panelsRef} className="flex flex-col items-center gap-4">
                {mainCwLabel && <CwTag label={mainCwLabel} />}
                {post.reply_to && (
                    <ContextPanel
                        icon={<Reply className="size-3.5" />}
                        cwBehavior={cwBehavior}
                        {...post.reply_to}
                    />
                )}
                {post.quoted_post && (
                    <ContextPanel
                        icon={<Quote className="size-3.5" />}
                        cwBehavior={cwBehavior}
                        {...post.quoted_post}
                    />
                )}
                {post.poll && (
                    <PollResults
                        poll={post.poll}
                        originalUrl={post.original_url}
                    />
                )}
                {post.link_url && (
                    <LinkCard
                        key={post.link_url}
                        url={post.link_url}
                        title={post.link_title}
                        description={post.link_description}
                        image={post.link_image}
                        favicon={post.link_favicon}
                        youtubeId={post.link_youtube_id}
                    />
                )}
                {post.hashtags.length > 0 && (
                    <div className="flex max-w-xl flex-wrap justify-center gap-1">
                        <HashtagPills hashtags={post.hashtags} />
                    </div>
                )}
            </div>
        </div>
    );
}
