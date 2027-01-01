import { AtSign } from 'lucide-react';
import { SiBluesky, SiMastodon } from 'react-icons/si';
import type { Post } from '@/types/post';

export type Provider = 'mastodon' | 'bluesky';

export const SOURCE_ICONS = {
    mastodon: SiMastodon,
    bluesky: SiBluesky,
    atproto: AtSign,
} as const;

/** The butterfly is only for accounts on Bluesky's own servers. Other atproto accounts get an @. */
export function sourceIconName(
    post: Pick<Post, 'source' | 'hosted_by_bluesky'>,
): keyof typeof SOURCE_ICONS {
    return post.hosted_by_bluesky === false ? 'atproto' : post.source;
}
