<?php

use App\Services\Bluesky\FeedLink;

it('reads feed links from any site', function (string $link, string $uri) {
    expect(FeedLink::toAtUri($link))->toBe($uri);
})->with([
    'bsky.app' => ['https://bsky.app/profile/bsky.app/feed/whats-hot', 'at://bsky.app/app.bsky.feed.generator/whats-hot'],
    'another site' => ['https://blacksky.community/profile/rude1.blacksky.team/feed/blacksky-photos', 'at://rude1.blacksky.team/app.bsky.feed.generator/blacksky-photos'],
    'a DID' => ['https://bsky.app/profile/did:plc:abc123/feed/cats', 'at://did:plc:abc123/app.bsky.feed.generator/cats'],
    'an encoded DID' => ['https://bsky.app/profile/did%3Aplc%3Aabc123/feed/cats', 'at://did:plc:abc123/app.bsky.feed.generator/cats'],
    'a mixed-case handle' => ['https://bsky.app/profile/Alice.Example/feed/Cats', 'at://alice.example/app.bsky.feed.generator/Cats'],
    'a query, fragment and slash' => ['https://bsky.app/profile/alice.example/feed/cats/?ref=1#top', 'at://alice.example/app.bsky.feed.generator/cats'],
    'spaces around it' => ['  https://bsky.app/profile/alice.example/feed/cats ', 'at://alice.example/app.bsky.feed.generator/cats'],
    'an AT URI' => ['at://did:plc:abc123/app.bsky.feed.generator/cats', 'at://did:plc:abc123/app.bsky.feed.generator/cats'],
]);

it('rejects anything that is not a feed link', function (string $link) {
    expect(FeedLink::toAtUri($link))->toBeNull();
})->with([
    'plain text' => ['cats'],
    'a profile' => ['https://bsky.app/profile/alice.example'],
    'a post' => ['https://bsky.app/profile/alice.example/post/abc'],
    'a list' => ['https://bsky.app/profile/alice.example/lists/abc'],
    'more path after the feed' => ['https://bsky.app/profile/alice.example/feed/cats/liked-by'],
    'not https' => ['http://bsky.app/profile/alice.example/feed/cats'],
    'not a handle' => ['https://bsky.app/profile/alice/feed/cats'],
    'not a DID' => ['https://bsky.app/profile/did:nope/feed/cats'],
    'a handle with a line break' => ['https://bsky.app/profile/alice.example%0A/feed/cats'],
    'a feed name with an encoded slash' => ['https://bsky.app/profile/alice.example/feed/cats%2Fdogs'],
    'a feed name of dots' => ['https://bsky.app/profile/alice.example/feed/..'],
    'an AT URI for a post' => ['at://did:plc:abc123/app.bsky.feed.post/abc'],
    'an AT URI for an account' => ['at://did:plc:abc123'],
]);
