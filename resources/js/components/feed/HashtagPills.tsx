import type { HashtagLink } from '@/types/post';

/** A post's hashtags as pills linking to the tag on its provider. */
export function HashtagPills({
    hashtags,
    color,
    vertical = false,
}: {
    hashtags: HashtagLink[];
    color?: string;
    /** Rotated text, for TextPost's tag column. */
    vertical?: boolean;
}) {
    return hashtags.map(({ tag, url }) => (
        <a
            key={tag}
            href={url}
            target="_blank"
            rel="noopener noreferrer"
            className={`rounded-full bg-white/10 ${vertical ? 'px-1.5 py-1.5 text-sm' : 'px-2 py-0.5 text-xs text-white/80'}`}
            style={{
                color,
                writingMode: vertical ? 'vertical-rl' : undefined,
            }}
        >
            #{tag}
        </a>
    ));
}
