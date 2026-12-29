import type { Post } from '@/types/post';

function extractFirstLink(html: string): string | null {
    const match = html.match(/href="([^"]+)"/);

    return match?.[1] ?? null;
}

function openInNewTab(url: string | null | undefined): void {
    if (url) {
        window.open(url, '_blank', 'noopener,noreferrer');
    }
}

export function openPost(post: Post | null): void {
    openInNewTab(post?.original_url);
}

/** Opens the page that a post links to, if it links to one. */
export function openPostLink(post: Post | null): void {
    openInNewTab(post && (post.link_url ?? extractFirstLink(post.body)));
}
