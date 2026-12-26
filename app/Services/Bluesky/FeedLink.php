<?php

namespace App\Services\Bluesky;

use App\Socialite\Bluesky\AccountResolver;

/**
 * Reads links to algorithmic feeds. Sites for atproto share bsky.app's link shape, so any site
 * is accepted. Bloom never contacts the site, only the person's own Bluesky server.
 */
class FeedLink
{
    private const WEB = '~^https://[^/?#]+/profile/([^/?#]+)/feed/([^/?#]+)/?(?:[?#].*)?$~iD';

    private const AT_URI = '~^at://([^/?#]+)/app\.bsky\.feed\.generator/([^/?#]+)$~D';

    private const FEED_NAME = '/^(?!\.{1,2}$)[a-z0-9._:\~-]{1,512}$/iD';

    /**
     * @return string|null The feed's AT URI, or null if the link isn't to a feed. The author in it
     *                     can be a handle, which can change, so save the URI the server returns.
     */
    public static function toAtUri(string $link): ?string
    {
        $link = trim($link);

        if (preg_match(self::WEB, $link, $parts) !== 1 && preg_match(self::AT_URI, $link, $parts) !== 1) {
            return null;
        }

        $author = rawurldecode($parts[1]);
        $author = str_starts_with($author, 'did:') ? $author : strtolower($author);
        $name = rawurldecode($parts[2]);

        if (! AccountResolver::isHandleOrDid($author) || preg_match(self::FEED_NAME, $name) !== 1) {
            return null;
        }

        return self::atUri($author, $name);
    }

    public static function atUri(string $author, string $name): string
    {
        return "at://{$author}/app.bsky.feed.generator/{$name}";
    }
}
