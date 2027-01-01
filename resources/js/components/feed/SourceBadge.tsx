import { SOURCE_ICONS, sourceIconName } from '@/lib/providers';
import type { Post } from '@/types/post';

const PROVIDER_LABELS = {
    mastodon: 'Mastodon',
    bluesky: 'Bluesky',
} as const;

export function SourceBadge({ post }: { post: Post }) {
    const Icon = SOURCE_ICONS[sourceIconName(post)];
    const isPublicFeed = post.feed_type && post.feed_type !== 'home';
    const label = isPublicFeed
        ? [PROVIDER_LABELS[post.source], post.feed_name]
              .filter(Boolean)
              .join(' — ')
        : // The icon is already an @.
          post.hosted_by_bluesky === false
          ? post.source_handle?.replace(/^@/, '')
          : post.source_handle;

    return (
        <div className="flex h-7 items-center gap-1.5 self-start rounded-full bg-white/10 px-2.5 text-xs text-white/60">
            <Icon className="size-3" />
            {label}
        </div>
    );
}
