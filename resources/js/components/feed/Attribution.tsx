import type { LucideIcon } from 'lucide-react';
import { Quote, Repeat2, Reply } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useState } from 'react';
import { useCwState } from '@/hooks/useCwState';
import {
    isCwLabelVisible,
    nestedCwLike,
    postCwLike,
    shouldShowCwOverlay,
} from '@/lib/cw';
import { absoluteTime, timeSince } from '@/lib/time-since';
import type { Post, QuotedPost, ReplyTo } from '@/types/post';
import type { ContentBehavior } from '@/types/preferences';
import { AuthorChip } from './AuthorChip';

function RelationIcon({
    icon: Icon,
    label,
}: {
    icon: LucideIcon;
    label: string;
}) {
    return (
        <span
            role="img"
            aria-label={label}
            title={label}
            className="shrink-0 text-white/30"
        >
            <Icon className="size-4" aria-hidden="true" />
        </span>
    );
}

function ChipLink({
    href,
    className,
    children,
}: {
    href: string;
    className: string;
    children: ReactNode;
}) {
    const classes = `flex items-center gap-2 text-left ${className}`;

    return href ? (
        <a
            href={href}
            target="_blank"
            rel="noopener noreferrer"
            className={classes}
        >
            {children}
        </a>
    ) : (
        <div className={classes}>{children}</div>
    );
}

const SECONDARY_CHIP_CLASS = 'shrink-0 md:min-w-0 md:shrink';

/** The author of a reply or quote box. */
function BoxedAuthor({
    boxed,
    cwBehavior,
}: {
    boxed: ReplyTo | QuotedPost;
    cwBehavior: ContentBehavior;
}) {
    const { isRevealed } = useCwState();
    const cwLabel =
        boxed.cw_is_author_level &&
        isCwLabelVisible(nestedCwLike(boxed), cwBehavior, isRevealed)
            ? boxed.cw_text
            : null;

    return (
        <ChipLink href={boxed.original_url} className={SECONDARY_CHIP_CLASS}>
            <AuthorChip
                name={boxed.author_name}
                avatar={boxed.author_avatar}
                emojis={boxed.emojis}
                account={boxed.author_handle}
                time={
                    boxed.created_at ? timeSince(boxed.created_at) : undefined
                }
                absoluteTime={
                    boxed.created_at
                        ? absoluteTime(boxed.created_at)
                        : undefined
                }
                cwLabel={cwLabel}
                compactOnMobile
            />
        </ChipLink>
    );
}

/**
 * Credits the people behind the post on screen. The author of its main text always
 * comes first, followed by whoever they reply to or quote, then whoever reposted it.
 */
export function Attribution({
    post,
    cwBehavior = 'show',
    besideMentions = false,
}: {
    post: Post;
    cwBehavior?: ContentBehavior;
    /** Whether mention chips share the row, leaving less room on narrow screens. */
    besideMentions?: boolean;
}) {
    // eslint-disable-next-line @eslint-react/use-state
    const [, setTick] = useState(0);
    useEffect(() => {
        const id = setInterval(() => setTick((t) => t + 1), 30_000);

        return () => clearInterval(id);
    }, []);

    const { isRevealed } = useCwState();
    // Only author-level CWs decorate AuthorChip — post-level CWs render as a tag
    // next to the post's hashtags (or a corner badge on a reply/quote box) instead.
    const mainCwLabel =
        post.cw_is_author_level &&
        isCwLabelVisible(postCwLike(post), cwBehavior, isRevealed)
            ? post.cw_text
            : null;

    // ContextPanel withholds the author's name while an author-level CW is unrevealed,
    // so naming them here would give away what the box is hiding.
    const isNameable = (boxed: ReplyTo | QuotedPost): boolean =>
        !(
            boxed.cw_is_author_level &&
            shouldShowCwOverlay(
                nestedCwLike(boxed),
                cwBehavior,
                'show',
                isRevealed,
            )
        );

    const replyTo =
        post.reply_to &&
        post.reply_to.author_handle !== post.author_handle &&
        isNameable(post.reply_to)
            ? post.reply_to
            : null;
    const quoted =
        post.quoted_post && isNameable(post.quoted_post)
            ? post.quoted_post
            : null;
    const otherChipCount = [replyTo, quoted, post.boosted_by].filter(
        Boolean,
    ).length;
    const hasOtherChips = otherChipCount > 0;
    // The parent row wraps on narrow screens, so a crowded set of chips can take a
    // whole line and still leave room for the author's name.
    const needsOwnLine =
        otherChipCount > 1 || (hasOtherChips && besideMentions);

    return (
        <div
            className={`flex min-w-0 flex-1 items-center gap-2 text-left ${
                needsOwnLine ? 'max-md:basis-full' : ''
            } ${hasOtherChips ? '' : 'max-md:grow-3 md:flex-initial'}`}
        >
            <ChipLink href={post.original_url} className="min-w-0">
                <AuthorChip
                    name={post.author_name}
                    avatar={post.author_avatar}
                    emojis={post.emojis}
                    account={post.author_handle}
                    time={timeSince(post.created_at)}
                    absoluteTime={absoluteTime(post.created_at)}
                    cwLabel={mainCwLabel}
                    highlighted={hasOtherChips}
                />
            </ChipLink>
            {replyTo && (
                <>
                    <RelationIcon icon={Reply} label="Replying to" />
                    <BoxedAuthor boxed={replyTo} cwBehavior={cwBehavior} />
                </>
            )}
            {quoted && (
                <>
                    <RelationIcon icon={Quote} label="Quoting" />
                    <BoxedAuthor boxed={quoted} cwBehavior={cwBehavior} />
                </>
            )}
            {post.boosted_by && (
                <>
                    <RelationIcon
                        icon={Repeat2}
                        label={
                            post.source === 'mastodon'
                                ? 'Boosted by'
                                : 'Reposted by'
                        }
                    />
                    <div
                        className={`flex items-center gap-2 ${SECONDARY_CHIP_CLASS}`}
                    >
                        <AuthorChip
                            name={post.boosted_by}
                            avatar={post.boosted_by_avatar ?? ''}
                            emojis={post.emojis}
                            account={post.boosted_by_handle ?? ''}
                            time={
                                post.boosted_by_created_at
                                    ? timeSince(post.boosted_by_created_at)
                                    : undefined
                            }
                            absoluteTime={
                                post.boosted_by_created_at
                                    ? absoluteTime(post.boosted_by_created_at)
                                    : undefined
                            }
                            compactOnMobile
                        />
                    </div>
                </>
            )}
        </div>
    );
}
