import { AtSign, Link as LinkIcon } from 'lucide-react';
import type React from 'react';
import { useCwState } from '@/hooks/useCwState';
import { nestedCwLike, postLevelCwLabel, shouldShowCwOverlay } from '@/lib/cw';
import type { CwCategory, MediaAttachment, Mention } from '@/types/post';
import type { ContentBehavior } from '@/types/preferences';
import { AuthorChip } from './AuthorChip';
import { CwTag } from './CwTag';
import { MentionChips } from './MentionChips';
import { getPanelClass } from './panel-class';

export function ContextPanel({
    icon,
    author_name,
    author_avatar,
    author_handle,
    emojis,
    body,
    original_url,
    chip_mentions,
    media = [],
    link_url = null,
    link_title = null,
    link_image = null,
    fullWidth = false,
    cw_text = null,
    cw_is_author_level = false,
    cw_label_source = null,
    cw_category = null,
    cw_categories,
    sensitive_media = false,
    cwBehavior = 'show',
}: {
    icon: React.ReactNode;
    author_name: string;
    author_avatar: string;
    author_handle: string;
    emojis: Record<string, string>;
    body: string;
    original_url: string;
    chip_mentions: Mention[];
    media?: MediaAttachment[];
    link_url?: string | null;
    link_title?: string | null;
    link_image?: string | null;
    fullWidth?: boolean;
    cw_text?: string | null;
    cw_is_author_level?: boolean;
    cw_label_source?: 'self' | 'external' | null;
    cw_category?: CwCategory | null;
    cw_categories?: CwCategory[];
    sensitive_media?: boolean;
    cwBehavior?: ContentBehavior;
}) {
    const { isRevealed, reveal, revealAlways } = useCwState();

    const cwPost = nestedCwLike({
        original_url,
        author_handle,
        cw_text,
        cw_is_author_level,
        sensitive_media,
        cw_category,
        cw_categories,
    });
    const showCwGate = shouldShowCwOverlay(
        cwPost,
        cwBehavior,
        'show',
        isRevealed,
    );

    // Post-level CWs get a corner badge on the box instead — only an author-level CW
    // decorates the chip here.
    const chip = (
        <AuthorChip
            name={author_name}
            avatar={author_avatar}
            emojis={emojis}
            account={author_handle}
            cwLabel={cw_is_author_level ? cw_text : null}
        />
    );
    const cwTagLabel = postLevelCwLabel({ cw_text, cw_is_author_level });
    // Sensitive media has no reveal mechanism here (unlike the top-level post, which
    // blurs and lets the viewer tap through) — simplest safe behaviour is to just not
    // show a thumbnail for it, rather than leaking it unblurred.
    const thumbnail = sensitive_media ? null : (media[0] ?? null);
    // A video's `url` is the raw video file, not an image — only its preview_url (a
    // static frame) is ever safe to put in an <img>, unlike an image's url/preview_url
    // which are both actual images. Mirrors ImageCarousel's same type-based split.
    const thumbnailSrc = thumbnail
        ? thumbnail.type === 'video'
            ? thumbnail.preview_url || null
            : thumbnail.preview_url || thumbnail.url || null
        : null;
    const previewSrc = sensitive_media ? null : (thumbnailSrc ?? link_image);
    // With no text beside it, the picture is the whole post, so a small thumbnail
    // would lose it. Full-width boxes sit under a post's own media, so they stay small.
    const showLargeMedia =
        !fullWidth && !body && !link_url && !sensitive_media && !!thumbnailSrc;
    let linkLabel = link_title || link_url;

    if (link_url && !link_title) {
        try {
            linkLabel = new URL(link_url).hostname;
        } catch {
            /* keep raw */
        }
    }

    // Inside the gate, the "Marked as X" / "Labelled as X" copy below already states
    // the label — showing it a second time on the chip badge would be redundant.
    const gatedChip = (
        <AuthorChip
            name={author_name}
            avatar={author_avatar}
            emojis={emojis}
            account={author_handle}
        />
    );

    const content = showCwGate ? (
        <>
            <div className="mb-2 flex items-center gap-1.5">
                <span className="text-white/40">{icon}</span>
                {cw_is_author_level ? (
                    <span className="text-sm text-white/70">This author</span>
                ) : (
                    gatedChip
                )}
            </div>
            <p className="text-sm text-white/70">
                {cw_label_source === 'external'
                    ? `Labelled as ${(cw_text ?? '').toLowerCase()}`
                    : `Marked as ${(cw_text ?? '').toLowerCase()}`}
            </p>
            <div className="mt-2 flex items-center gap-2">
                <button
                    type="button"
                    onClick={(e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        reveal(cwPost);
                    }}
                    className="rounded-full bg-white/20 px-3 py-1 text-xs hover:bg-white/30"
                >
                    {cw_is_author_level ? 'Show author' : 'Show anyway'}
                </button>
                {!cw_is_author_level && (
                    <button
                        type="button"
                        onClick={(e) => {
                            e.preventDefault();
                            e.stopPropagation();
                            revealAlways(cwPost);
                        }}
                        className="rounded-full bg-white/10 px-3 py-1 text-xs hover:bg-white/30"
                    >
                        Always
                    </button>
                )}
            </div>
        </>
    ) : (
        <>
            <div className="mb-2 flex items-center gap-1.5">
                <span className="text-white/40">{icon}</span>
                {chip}
            </div>
            <div className="flex items-start gap-3">
                <div className="min-w-0 flex-1">
                    {body && <p className="whitespace-pre-wrap">{body}</p>}
                    {link_url && (
                        <p
                            data-testid="context-link"
                            className="mt-1 flex items-center gap-1.5 text-sm text-white/70"
                        >
                            <LinkIcon className="size-3.5 shrink-0" />
                            <span className="line-clamp-2">{linkLabel}</span>
                        </p>
                    )}
                    {chip_mentions.length > 0 && (
                        <div className="mt-2 flex items-center gap-2">
                            <AtSign className="size-4 shrink-0 text-white/30" />
                            <MentionChips mentions={chip_mentions} />
                        </div>
                    )}
                </div>
                {previewSrc && !showLargeMedia && (
                    <img
                        src={previewSrc}
                        alt={thumbnail?.alt_text ?? ''}
                        data-testid="reply-thumbnail"
                        loading="lazy"
                        decoding="async"
                        className="size-14 shrink-0 rounded-lg object-cover"
                    />
                )}
            </div>
            {showLargeMedia && thumbnailSrc && (
                <img
                    src={thumbnailSrc}
                    alt={thumbnail?.alt_text ?? ''}
                    data-testid="context-media"
                    decoding="async"
                    className="mx-auto h-[30vh] w-auto max-w-full rounded-lg object-contain"
                />
            )}
            {cwTagLabel && (
                <CwTag
                    label={cwTagLabel}
                    className="absolute right-2 bottom-2"
                />
            )}
        </>
    );

    const panelClass = `${getPanelClass({ fullWidth, wide: showLargeMedia && !showCwGate })} relative`;

    if (showCwGate) {
        return <div className={panelClass}>{content}</div>;
    }

    if (original_url) {
        return (
            <a
                href={original_url}
                target="_blank"
                rel="noopener noreferrer"
                className={`${panelClass} hover:bg-white/20`}
            >
                {content}
            </a>
        );
    }

    return <div className={panelClass}>{content}</div>;
}
