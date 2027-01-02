import type { Provider } from '@/lib/providers';

export interface MediaAttachment {
    type: 'image' | 'video';
    url: string;
    preview_url: string | null;
    alt_text: string | null;
}

export interface Mention {
    handle: string;
    display_name: string;
    avatar: string;
    profile_url: string;
}

/** Bluesky's moderation-label taxonomy collapsed to whitelistable buckets; Mastodon's freeform spoiler_text always maps to 'generic'. */
export type CwCategory = 'adult' | 'graphic' | 'safety' | 'generic';

interface CwFields {
    cw_text: string | null;
    cw_is_author_level: boolean;
    /** Who applied the content warning. 'self' = author labelled their own content; 'external' = third-party labeller (Bluesky only); null = no CW (cw_text is also null). */
    cw_label_source: 'self' | 'external' | null;
    cw_category: CwCategory | null;
    /** Every whitelistable category the CW touches; absent on older cached payloads. */
    cw_categories?: CwCategory[];
    sensitive_media: boolean;
}

export interface ReplyTo extends CwFields {
    link_url?: string | null;
    link_title?: string | null;
    link_image?: string | null;
    author_name: string;
    author_handle: string;
    author_avatar: string;
    original_url: string;
    body: string;
    created_at: string | null;
    chip_mentions: Mention[];
    emojis: Record<string, string>;
    media: MediaAttachment[];
}

export interface QuotedPost extends CwFields {
    link_url?: string | null;
    link_title?: string | null;
    link_image?: string | null;
    author_name: string;
    author_handle: string;
    author_avatar: string;
    original_url: string;
    body: string;
    created_at: string | null;
    chip_mentions: Mention[];
    emojis: Record<string, string>;
    /** Absent on older cached payloads. */
    media?: MediaAttachment[];
}

export interface PollOption {
    readonly title: string;
    /** Null if per-option vote counts are hidden until the poll closes. */
    readonly votes_count: number | null;
}

export interface HashtagLink {
    readonly tag: string;
    /** Derived from `tag` server-side (PostNormalizer::hashtagUrl) — not independently settable. */
    readonly url: string;
}

export interface Poll {
    readonly id: string;
    readonly expires_at: string | null;
    readonly expired: boolean;
    readonly multiple: boolean;
    readonly votes_count: number;
    readonly options: readonly PollOption[];
    readonly voted: boolean;
    readonly own_votes: readonly number[];
}

export interface Post extends CwFields {
    id: string;
    source: Provider;
    source_handle: string | null;
    source_instance: string | null;
    /** Whether the account this came from is on Bluesky's own servers. Only set on atproto 'home' posts. */
    hosted_by_bluesky?: boolean;
    /** Absent on older cached payloads; treat as 'home' when missing. */
    feed_type?: 'home' | 'public_mastodon' | 'bluesky_feed';
    /** Display name for a public feed (instance host, or feed name) — null on 'home' posts. */
    feed_name?: string | null;
    author_name: string;
    author_handle: string;
    author_avatar: string;
    author_banner: string | null;
    body: string;
    media: MediaAttachment[];
    created_at: string;
    original_url: string;
    link_url: string | null;
    link_title: string | null;
    link_description: string | null;
    link_image: string | null;
    link_favicon: string | null;
    link_youtube_id: string | null;
    reply_to: ReplyTo | null;
    quoted_post: QuotedPost | null;
    boosted_by: string | null;
    boosted_by_avatar: string | null;
    boosted_by_handle: string | null;
    boosted_by_created_at: string | null;
    emojis: Record<string, string>;
    /** Normalised hashtags: lowercase, no leading '#', deduplicated, with a precomputed provider link. */
    hashtags: HashtagLink[];
    /** Mentions classified as incidental — stripped from `body`, shown as chips. Empty if none, or if disabled for this viewer. */
    chip_mentions: Mention[];
    /** Absent on Bluesky posts (no poll concept). Explicit null on a Mastodon post with no poll. */
    poll?: Poll | null;
    /**
     * Self-reply chain (tweetstorm) this post starts, including itself as the first entry —
     * absent for a post that isn't a detected thread head. Each entry's own `reply_to` is
     * always null (they're rendered as one sequential group, not as replies-to-each-other).
     */
    thread?: Post[];
    /**
     * Only on `thread` entries: true if this post was in the fetched timeline in its own right
     * before being folded into the thread, and could be shown by itself.
     */
    in_timeline?: boolean;
}

export interface FeedResponse {
    posts: Post[];
    next_cursor: string | null;
}
