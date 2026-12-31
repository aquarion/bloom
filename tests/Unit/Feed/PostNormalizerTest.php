<?php

use App\Services\Feed\PostNormalizer;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

uses(TestCase::class);

it('normalises a mastodon status to unified post format', function () {
    $status = [
        'id' => '109123456789',
        'content' => '<p>hello <strong>world</strong></p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/109123456789',
        'account' => [
            'display_name' => 'Test User',
            'acct' => 'user',
            'avatar' => 'https://mastodon.example/avatars/original/user.jpg',
        ],
        'media_attachments' => [
            [
                'type' => 'image',
                'url' => 'https://mastodon.example/media/img.jpg',
                'preview_url' => 'https://mastodon.example/media/img_small.jpg',
                'description' => 'A photo',
            ],
        ],
    ];

    $normalizer = new PostNormalizer;
    $post = $normalizer->fromMastodon($status, 'mastodon.example');

    expect($post['id'])->toBe('mastodon_109123456789')
        ->and($post['source'])->toBe('mastodon')
        ->and($post['body'])->toBe('hello world')
        ->and($post['author_name'])->toBe('Test User')
        ->and($post['author_handle'])->toBe('@user@mastodon.example')
        ->and($post['author_avatar'])->toBe('https://mastodon.example/avatars/original/user.jpg')
        ->and($post['original_url'])->toBe('https://mastodon.example/@user/109123456789')
        ->and($post['media'][0]['type'])->toBe('image')
        ->and($post['media'][0]['alt_text'])->toBe('A photo');
});

it('normalises a mastodon video attachment', function () {
    $status = [
        'id' => '999',
        'content' => '',
        'created_at' => '2024-01-15T12:00:00.000Z',
        'url' => 'https://mastodon.example/@bob/999',
        'account' => [
            'display_name' => 'Bob',
            'acct' => 'bob',
            'avatar' => 'https://mastodon.example/avatars/bob.jpg',
        ],
        'media_attachments' => [
            [
                'type' => 'video',
                'url' => 'https://mastodon.example/media/video.mp4',
                'preview_url' => 'https://mastodon.example/media/video_thumb.jpg',
                'description' => 'A cat video',
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['media'])->toHaveCount(1)
        ->and($post['media'][0]['type'])->toBe('video')
        ->and($post['media'][0]['url'])->toBe('https://mastodon.example/media/video.mp4')
        ->and($post['media'][0]['preview_url'])->toBe('https://mastodon.example/media/video_thumb.jpg')
        ->and($post['media'][0]['alt_text'])->toBe('A cat video');
});

it('normalises a bluesky feed view post to unified post format', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'hello bluesky', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => [
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/avatar.jpg',
            ],
            'embed' => [
                '$type' => 'app.bsky.embed.images#view',
                'images' => [
                    [
                        'fullsize' => 'https://cdn.bsky.app/img.jpg',
                        'thumb' => 'https://cdn.bsky.app/img_thumb.jpg',
                        'alt' => 'Sky photo',
                    ],
                ],
            ],
        ],
    ];

    $normalizer = new PostNormalizer;
    $post = $normalizer->fromBluesky($feedPost);

    expect($post['id'])->toBe('bluesky_at://did:plc:abc/app.bsky.feed.post/xyz')
        ->and($post['source'])->toBe('bluesky')
        ->and($post['body'])->toBe('hello bluesky')
        ->and($post['author_name'])->toBe('Alice')
        ->and($post['author_handle'])->toBe('@alice.bsky.social')
        ->and($post['author_avatar'])->toBe('https://cdn.bsky.app/avatar.jpg')
        ->and($post['original_url'])->toBe('https://bsky.app/profile/alice.bsky.social/post/xyz')
        ->and($post['media'][0]['type'])->toBe('image')
        ->and($post['media'][0]['alt_text'])->toBe('Sky photo');
});

it('falls back to handle when bluesky post author has no displayName key at all', function () {
    // Bluesky's displayName is optional — an account that never set one omits the key
    // entirely rather than sending an empty string, which threw "Undefined array key"
    // in production when accessed without a null coalesce.
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'hello bluesky', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => [
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/avatar.jpg',
            ],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['author_name'])->toBe('alice.bsky.social');
});

it('does not double-append instance to federated mastodon author handle', function () {
    $status = [
        'id' => '1',
        'content' => '<p>hello</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://remote.social/@user@remote.social/1',
        'account' => ['display_name' => 'User', 'acct' => 'user@remote.social', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'myinstance.com');

    expect($post['author_handle'])->toBe('@user@remote.social');
});

it('strips html entities from mastodon post body', function () {
    $status = [
        'id' => '1',
        'content' => '<p>We &lt;3 open source &amp; free software</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['body'])->toBe('We <3 open source & free software');
});

it('returns empty media array when post has no attachments', function () {
    $status = [
        'id' => '1',
        'content' => '<p>text only</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['media'])->toBe([]);
});

it('strips urls from post body and exposes first as link_url', function () {
    $long = 'https://example.com/very/long/path/that/exceeds/the/limit/by/quite/a/lot';
    $status = [
        'id' => '1',
        'content' => "<p>Check this out {$long}</p>",
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['body'])->toBe('Check this out')
        ->and($post['link_url'])->toBe($long);
});

it('uses reblogged content and author for mastodon boosts', function () {
    $status = [
        'id' => '999',
        'content' => '',
        'created_at' => '2024-01-15T12:00:00.000Z',
        'url' => 'https://mastodon.example/@booster/999',
        'account' => ['display_name' => 'Booster', 'acct' => 'booster', 'avatar' => ''],
        'media_attachments' => [],
        'reblog' => [
            'id' => '456',
            'content' => '<p>original content</p>',
            'created_at' => '2024-01-14T10:00:00.000Z',
            'url' => 'https://mastodon.social/@original/456',
            'account' => ['display_name' => 'Original', 'acct' => 'original', 'avatar' => 'https://mastodon.social/avatar.jpg'],
            'media_attachments' => [],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['body'])->toBe('original content')
        ->and($post['author_name'])->toBe('Original')
        ->and($post['author_handle'])->toBe('@original@mastodon.social')
        ->and($post['original_url'])->toBe('https://mastodon.social/@original/456')
        ->and($post['boosted_by'])->toBe('Booster');
});

it('sets boosted_by to null for non-reblog mastodon posts', function () {
    $status = [
        'id' => '1',
        'content' => '<p>hi</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['boosted_by'])->toBeNull();
});

it('preserves paragraph breaks in mastodon post body', function () {
    $status = [
        'id' => '1',
        'content' => '<p>First paragraph</p><p>Second paragraph</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['body'])->toBe("First paragraph\nSecond paragraph");
});

it('sets boosted_by for bluesky reposts', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'reposted content', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Author', 'handle' => 'author.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
        'reason' => [
            '$type' => 'app.bsky.feed.defs#reasonRepost',
            'by' => ['displayName' => 'Reposter', 'handle' => 'reposter.bsky.social'],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['boosted_by'])->toBe('Reposter');
});

it('sets reply_to for a bluesky repost of a reply', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/reply123',
            'record' => ['text' => 'reply that was reposted', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Author', 'handle' => 'author.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
        'reason' => [
            '$type' => 'app.bsky.feed.defs#reasonRepost',
            'by' => ['displayName' => 'Reposter', 'handle' => 'reposter.bsky.social'],
        ],
        'reply' => [
            'parent' => [
                'uri' => 'at://did:plc:xyz/app.bsky.feed.post/parent456',
                'record' => ['text' => 'original parent body'],
                'author' => [
                    'displayName' => 'Parent Author',
                    'handle' => 'parent.bsky.social',
                    'avatar' => 'https://cdn.bsky.app/parent.jpg',
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['reply_to'])->not->toBeNull()
        ->and($post['reply_to']['author_name'])->toBe('Parent Author')
        ->and($post['reply_to']['author_handle'])->toBe('@parent.bsky.social')
        ->and($post['boosted_by'])->toBe('Reposter');
});

it('sets boosted_by to null for regular bluesky posts', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'regular post', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Author', 'handle' => 'author.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['boosted_by'])->toBeNull();
});

it('sets quoted_post for bluesky record embeds', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'post body', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Author', 'handle' => 'author.bsky.social', 'avatar' => ''],
            'embed' => [
                '$type' => 'app.bsky.embed.record#view',
                'record' => [
                    '$type' => 'app.bsky.embed.record#viewRecord',
                    'uri' => 'at://did:plc:xyz/app.bsky.feed.post/quoteid',
                    'author' => ['displayName' => 'Quoted User', 'handle' => 'quoted.bsky.social', 'avatar' => 'https://cdn.bsky.app/quoted.jpg'],
                    'value' => ['text' => 'quoted body'],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['quoted_post'])->toBe([
        'author_name' => 'Quoted User',
        'author_handle' => '@quoted.bsky.social',
        'author_avatar' => 'https://cdn.bsky.app/quoted.jpg',
        'original_url' => 'https://bsky.app/profile/quoted.bsky.social/post/quoteid',
        'body' => 'quoted body',
        'chip_mentions' => [],
        'link_url' => null,
        'link_title' => null,
        'link_image' => null,
        'cw_text' => null,
        'cw_is_author_level' => false,
        'cw_label_source' => null,
        'cw_category' => null,
        'cw_categories' => [],
        'sensitive_media' => false,
        'created_at' => null,
        'emojis' => [],
        'media' => [],
    ]);
});

it('sets quoted_post for bluesky recordWithMedia embeds', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'post body', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Author', 'handle' => 'author.bsky.social', 'avatar' => ''],
            'embed' => [
                '$type' => 'app.bsky.embed.recordWithMedia#view',
                'record' => [
                    'record' => [
                        '$type' => 'app.bsky.embed.record#viewRecord',
                        'uri' => 'at://did:plc:xyz/app.bsky.feed.post/mediaquote',
                        'author' => ['displayName' => 'Quoted User', 'handle' => 'quoted.bsky.social', 'avatar' => 'https://cdn.bsky.app/quoted.jpg'],
                        'value' => ['text' => 'quoted body with media'],
                    ],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['quoted_post'])->toBe([
        'author_name' => 'Quoted User',
        'author_handle' => '@quoted.bsky.social',
        'author_avatar' => 'https://cdn.bsky.app/quoted.jpg',
        'original_url' => 'https://bsky.app/profile/quoted.bsky.social/post/mediaquote',
        'body' => 'quoted body with media',
        'chip_mentions' => [],
        'link_url' => null,
        'link_title' => null,
        'link_image' => null,
        'cw_text' => null,
        'cw_is_author_level' => false,
        'cw_label_source' => null,
        'cw_category' => null,
        'cw_categories' => [],
        'sensitive_media' => false,
        'created_at' => null,
        'emojis' => [],
        'media' => [],
    ]);
});

/**
 * @param  array<int, array<string, mixed>>  $embeds
 * @return array<string, mixed>
 */
function blueskyPostQuoting(string $quotedText, array $embeds): array
{
    return [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'ooof', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Author', 'handle' => 'author.bsky.social', 'avatar' => ''],
            'embed' => [
                '$type' => 'app.bsky.embed.record#view',
                'record' => [
                    '$type' => 'app.bsky.embed.record#viewRecord',
                    'uri' => 'at://did:plc:xyz/app.bsky.feed.post/quoteid',
                    'author' => ['displayName' => 'Quoted User', 'handle' => 'quoted.bsky.social', 'avatar' => ''],
                    'value' => ['text' => $quotedText],
                    'embeds' => $embeds,
                ],
            ],
        ],
    ];
}

it('includes the media of a bluesky quoted post, with or without text', function (string $quotedText, bool $besideAnotherQuote) {
    $images = [
        '$type' => 'app.bsky.embed.images#view',
        'images' => [['fullsize' => 'https://cdn.bsky.app/full.jpg', 'thumb' => 'https://cdn.bsky.app/thumb.jpg', 'alt' => 'a proverb']],
    ];
    $embed = $besideAnotherQuote
        ? ['$type' => 'app.bsky.embed.recordWithMedia#view', 'media' => $images, 'record' => []]
        : $images;

    $post = (new PostNormalizer)->fromBluesky(blueskyPostQuoting($quotedText, [$embed]));

    expect($post['quoted_post']['author_name'])->toBe('Quoted User')
        ->and($post['quoted_post']['body'])->toBe($quotedText)
        ->and($post['quoted_post']['media'])->toBe([[
            'type' => 'image',
            'url' => 'https://cdn.bsky.app/full.jpg',
            'preview_url' => 'https://cdn.bsky.app/thumb.jpg',
            'alt_text' => 'a proverb',
        ]])
        // The quoted picture belongs to the quote, not to the post itself.
        ->and($post['media'])->toBe([]);
})->with([
    'image only' => ['', false],
    'image and text' => ['look at this', false],
    'image and its own quote' => ['', true],
]);

it('includes the link card of a link-only bluesky quoted post', function () {
    $post = (new PostNormalizer)->fromBluesky(blueskyPostQuoting('', [[
        '$type' => 'app.bsky.embed.external#view',
        'external' => ['uri' => 'https://example.com/story', 'title' => 'A Story', 'description' => '', 'thumb' => 'https://cdn.bsky.app/s.jpg'],
    ]]));

    expect($post['quoted_post']['link_url'])->toBe('https://example.com/story')
        ->and($post['quoted_post']['link_title'])->toBe('A Story')
        ->and($post['quoted_post']['link_image'])->toBe('https://cdn.bsky.app/s.jpg');
});

it('sets quoted_post to null when the bluesky quoted post has nothing to show', function () {
    $post = (new PostNormalizer)->fromBluesky(blueskyPostQuoting(' ', []));

    expect($post['quoted_post'])->toBeNull();
});

it('includes the media of a mastodon quoted post', function () {
    $status = [
        'id' => '1',
        'content' => '<p>ooof</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'quote' => ['state' => 'accepted', 'quoted_status' => [
            'account' => ['display_name' => 'Bob', 'acct' => 'bob', 'avatar' => ''],
            'url' => 'https://mastodon.example/@bob/2',
            'content' => '',
            'media_attachments' => [['type' => 'image', 'url' => 'https://mastodon.example/full.jpg', 'preview_url' => 'https://mastodon.example/small.jpg', 'description' => 'a proverb']],
        ]],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['quoted_post']['media'])->toBe([[
        'type' => 'image',
        'url' => 'https://mastodon.example/full.jpg',
        'preview_url' => 'https://mastodon.example/small.jpg',
        'alt_text' => 'a proverb',
    ]]);
});

it('extracts media from bluesky recordWithMedia embeds', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'post with image and quote', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Author', 'handle' => 'author.bsky.social', 'avatar' => ''],
            'embed' => [
                '$type' => 'app.bsky.embed.recordWithMedia#view',
                'media' => [
                    '$type' => 'app.bsky.embed.images#view',
                    'images' => [
                        [
                            'fullsize' => 'https://cdn.bsky.app/img/full.jpg',
                            'thumb' => 'https://cdn.bsky.app/img/thumb.jpg',
                            'alt' => 'a photo',
                        ],
                    ],
                ],
                'record' => [
                    'record' => [
                        '$type' => 'app.bsky.embed.record#viewRecord',
                        'uri' => 'at://did:plc:xyz/app.bsky.feed.post/quoted',
                        'author' => ['displayName' => 'Quoted', 'handle' => 'quoted.bsky.social', 'avatar' => ''],
                        'value' => ['text' => 'quoted body'],
                    ],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['media'])->toBe([
        [
            'type' => 'image',
            'url' => 'https://cdn.bsky.app/img/full.jpg',
            'preview_url' => 'https://cdn.bsky.app/img/thumb.jpg',
            'alt_text' => 'a photo',
        ],
    ]);
});

it('falls back to handle when bluesky quoted post author has no displayName', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'post body', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Author', 'handle' => 'author.bsky.social', 'avatar' => ''],
            'embed' => [
                '$type' => 'app.bsky.embed.record#view',
                'record' => [
                    '$type' => 'app.bsky.embed.record#viewRecord',
                    'uri' => 'at://did:plc:xyz/app.bsky.feed.post/quoteid',
                    'author' => ['displayName' => '', 'handle' => 'noname.bsky.social', 'avatar' => ''],
                    'value' => ['text' => 'body'],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['quoted_post']['author_name'])->toBe('noname.bsky.social');
});

it('falls back to acct when mastodon display_name is empty', function () {
    $status = [
        'id' => '1',
        'content' => '<p>hi</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => '', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['author_name'])->toBe('user');
});

it('extracts link_url from mastodon html anchor tags, skipping mentions and hashtags', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Hey <a href="https://mastodon.example/@someone" class="u-url mention">@someone</a> see <a href="https://example.com/article" target="_blank">https://example.com/article</a></p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_url'])->toBe('https://example.com/article')
        ->and($post['body'])->toBe('Hey @someone see');
});

it('substitutes mastodon custom emoji shortcodes with image urls', function () {
    $status = [
        'id' => '1',
        'content' => '<p>hello world</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => [
            'display_name' => 'Test :wave:',
            'acct' => 'user',
            'avatar' => '',
            'emojis' => [
                ['shortcode' => 'wave', 'url' => 'https://mastodon.example/emoji/wave.png'],
            ],
        ],
        'media_attachments' => [],
        'emojis' => [
            ['shortcode' => 'bloom', 'url' => 'https://mastodon.example/emoji/bloom.png'],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['emojis'])->toBe([
        'bloom' => 'https://mastodon.example/emoji/bloom.png',
        'wave' => 'https://mastodon.example/emoji/wave.png',
    ]);
});

it('ignores emoji with unsafe urls', function () {
    $status = [
        'id' => '1',
        'content' => '<p>hi</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => '', 'emojis' => []],
        'media_attachments' => [],
        'emojis' => [
            ['shortcode' => 'bad', 'url' => 'javascript:alert(1)'],
            ['shortcode' => 'good', 'url' => 'https://mastodon.example/emoji/good.png'],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['emojis'])->toBe(['good' => 'https://mastodon.example/emoji/good.png']);
});

it('includes booster account emoji in the map', function () {
    $status = [
        'id' => '999',
        'content' => '',
        'created_at' => '2024-01-15T12:00:00.000Z',
        'url' => 'https://mastodon.example/@booster/999',
        'account' => [
            'display_name' => 'Booster :tada:',
            'acct' => 'booster',
            'avatar' => '',
            'emojis' => [
                ['shortcode' => 'tada', 'url' => 'https://mastodon.example/emoji/tada.png'],
            ],
        ],
        'media_attachments' => [],
        'reblog' => [
            'id' => '456',
            'content' => '<p>original</p>',
            'created_at' => '2024-01-14T10:00:00.000Z',
            'url' => 'https://mastodon.social/@original/456',
            'account' => ['display_name' => 'Original', 'acct' => 'original', 'avatar' => '', 'emojis' => []],
            'media_attachments' => [],
            'emojis' => [],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['emojis'])->toBe(['tada' => 'https://mastodon.example/emoji/tada.png'])
        ->and($post['boosted_by'])->toBe('Booster :tada:');
});

it('includes author_banner from mastodon account header', function () {
    $status = [
        'id' => '1',
        'content' => '<p>hi</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => [
            'display_name' => 'User',
            'acct' => 'user',
            'avatar' => 'https://mastodon.example/avatars/user.jpg',
            'header' => 'https://mastodon.example/headers/user.jpg',
        ],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['author_banner'])->toBe('https://mastodon.example/headers/user.jpg');
});

it('sets author_banner to null when mastodon account has no header', function () {
    $status = [
        'id' => '1',
        'content' => '<p>hi</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['author_banner'])->toBeNull();
});

it('includes author_banner from bluesky author banner', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'hello', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => [
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/avatar.jpg',
                'banner' => 'https://cdn.bsky.app/banner.jpg',
            ],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['author_banner'])->toBe('https://cdn.bsky.app/banner.jpg');
});

it('sets author_banner to null when bluesky author has no banner', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'hello', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['author_banner'])->toBeNull();
});

it('returns empty emojis array for bluesky posts', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'hello', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['emojis'])->toBe([]);
});

it('sets link_url to null when mastodon post has no external links', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Just a plain post</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_url'])->toBeNull();
});

it('extracts link_url from bluesky post text', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'Check this out https://example.com/article cool', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['link_url'])->toBe('https://example.com/article')
        ->and($post['body'])->toBe('Check this out cool');
});

it('prefers bluesky external embed url over text url', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'See https://text-url.com', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => [
                '$type' => 'app.bsky.embed.external#view',
                'external' => ['uri' => 'https://embed-url.com/article', 'title' => 'Article', 'description' => ''],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['link_url'])->toBe('https://embed-url.com/article');
});

it('uses bluesky external embed description and thumb as link_description and link_image', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'article', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => [
                '$type' => 'app.bsky.embed.external#view',
                'external' => [
                    'uri' => 'https://embed-url.com/article',
                    'title' => 'Article',
                    'description' => 'A short summary',
                    'thumb' => 'https://cdn.bsky.app/img/thumbnail.jpg',
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['link_description'])->toBe('A short summary')
        ->and($post['link_image'])->toBe('https://cdn.bsky.app/img/thumbnail.jpg');
});

it('normalizes an empty bluesky external embed description to null', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'article', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => [
                '$type' => 'app.bsky.embed.external#view',
                'external' => ['uri' => 'https://embed-url.com/article', 'title' => 'Article', 'description' => ''],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['link_description'])->toBeNull()
        ->and($post['link_image'])->toBeNull();
});

it('sets link_description and link_image to null when bluesky post has no external embed', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'just text', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['link_description'])->toBeNull()
        ->and($post['link_image'])->toBeNull();
});

it('uses bluesky recordWithMedia external description and thumb as link_description and link_image', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'article', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => [
                '$type' => 'app.bsky.embed.recordWithMedia#view',
                'media' => [
                    '$type' => 'app.bsky.embed.external#view',
                    'external' => [
                        'uri' => 'https://embed-url.com/article',
                        'title' => 'Article',
                        'description' => 'Media summary',
                        'thumb' => 'https://cdn.bsky.app/img/media-thumb.jpg',
                    ],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['link_description'])->toBe('Media summary')
        ->and($post['link_image'])->toBe('https://cdn.bsky.app/img/media-thumb.jpg');
});

it('uses mastodon card title as link_title', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Check this out https://example.com/article</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'card' => [
            'url' => 'https://example.com/article',
            'title' => 'An Example Article',
            'description' => 'Some description',
            'image' => 'https://example.com/og.jpg',
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_title'])->toBe('An Example Article');
});

it('uses mastodon card description and image as link_description and link_image', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Check this out https://example.com/article</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'card' => [
            'url' => 'https://example.com/article',
            'title' => 'An Example Article',
            'description' => 'Some description',
            'image' => 'https://example.com/og.jpg',
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_description'])->toBe('Some description')
        ->and($post['link_image'])->toBe('https://example.com/og.jpg');
});

it('normalizes an empty mastodon card description to null', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Check this out https://example.com/article</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'card' => [
            'url' => 'https://example.com/article',
            'title' => 'Article',
            'description' => '',
            'image' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_description'])->toBeNull()
        ->and($post['link_image'])->toBeNull();
});

it('rejects an unsafe mastodon card image scheme', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Check this out https://example.com/article</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'card' => [
            'url' => 'https://example.com/article',
            'title' => 'Article',
            'description' => 'desc',
            'image' => 'javascript:alert(1)',
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_image'])->toBeNull();
});

it('sets link_description and link_image to null when mastodon post has no link', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Just a plain post</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_description'])->toBeNull()
        ->and($post['link_image'])->toBeNull();
});

it('prefers mastodon card url over extracted link_url', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Check this out https://t.co/short</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'card' => [
            'url' => 'https://example.com/full-article',
            'title' => 'Article',
            'description' => '',
            'image' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_url'])->toBe('https://example.com/full-article');
});

it('derives link_favicon from link_url domain using favicone for mastodon posts', function () {
    $status = [
        'id' => '1',
        'content' => '<p>article</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'card' => ['url' => 'https://www.bbc.co.uk/news/article', 'title' => 'News', 'description' => '', 'image' => null],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_favicon'])->toBe('https://favicone.com/www.bbc.co.uk');
});

it('sets link_favicon to null when mastodon post has no link', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Just a plain post</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_favicon'])->toBeNull();
});

it('derives link_favicon from link_url domain using favicone for bluesky external embed', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'article', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => [
                '$type' => 'app.bsky.embed.external#view',
                'external' => [
                    'uri' => 'https://www.theverge.com/article',
                    'title' => 'The Article',
                    'description' => '',
                    'thumb' => 'https://cdn.bsky.app/img/thumbnail.jpg',
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['link_favicon'])->toBe('https://favicone.com/www.theverge.com');
});

it('sets link_favicon to null when bluesky post has no external embed', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'just text', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['link_favicon'])->toBeNull();
});

it('extracts link_youtube_id from a mastodon card watch url', function () {
    $status = [
        'id' => '1',
        'content' => '<p>check this out</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'card' => ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=30s', 'title' => 'A Video', 'description' => '', 'image' => null],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_youtube_id'])->toBe('dQw4w9WgXcQ');
});

it('extracts link_youtube_id from a bluesky external embed watch url', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'video', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => [
                '$type' => 'app.bsky.embed.external#view',
                'external' => ['uri' => 'https://youtu.be/dQw4w9WgXcQ', 'title' => 'A Video', 'description' => ''],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['link_youtube_id'])->toBe('dQw4w9WgXcQ');
});

it('extracts link_youtube_id from a youtube shorts url', function () {
    $status = [
        'id' => '1',
        'content' => '<p>check this out</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'card' => ['url' => 'https://m.youtube.com/shorts/dQw4w9WgXcQ', 'title' => 'A Short', 'description' => '', 'image' => null],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_youtube_id'])->toBe('dQw4w9WgXcQ');
});

it('sets link_youtube_id to null for non-youtube links', function () {
    $status = [
        'id' => '1',
        'content' => '<p>check this out</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'card' => ['url' => 'https://example.com/article', 'title' => 'Article', 'description' => '', 'image' => null],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_youtube_id'])->toBeNull();
});

it('sets link_youtube_id to null when there is no link at all', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Just a plain post</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_youtube_id'])->toBeNull();
});

it('rejects a malformed youtube watch url with no video id', function () {
    $status = [
        'id' => '1',
        'content' => '<p>check this out</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'card' => ['url' => 'https://www.youtube.com/watch?list=PL123', 'title' => 'Playlist', 'description' => '', 'image' => null],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['link_youtube_id'])->toBeNull();
});

it('includes author identity and url in mastodon reply_to', function () {
    $parent = [
        'url' => 'https://mastodon.social/@original/456',
        'content' => '<p>This is the parent post body</p>',
        'account' => [
            'display_name' => 'Original User',
            'acct' => 'original',
            'avatar' => 'https://mastodon.social/avatars/original.jpg',
        ],
    ];

    $status = [
        'id' => '789',
        'content' => '<p>Reply text</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/789',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', $parent);

    expect($post['reply_to'])->toBe([
        'author_name' => 'Original User',
        'author_handle' => '@original@mastodon.social',
        'author_avatar' => 'https://mastodon.social/avatars/original.jpg',
        'original_url' => 'https://mastodon.social/@original/456',
        'body' => 'This is the parent post body',
        'chip_mentions' => [],
        'link_url' => null,
        'link_title' => null,
        'link_image' => null,
        'cw_text' => null,
        'cw_is_author_level' => false,
        'cw_label_source' => null,
        'cw_category' => null,
        'cw_categories' => [],
        'sensitive_media' => false,
        'created_at' => null,
        'emojis' => [],
        'media' => [],
    ]);
});

it('includes the parent post\'s media in mastodon reply_to', function () {
    $parent = [
        'url' => 'https://mastodon.social/@original/456',
        'content' => '<p>look at this</p>',
        'account' => [
            'display_name' => 'Original User',
            'acct' => 'original',
            'avatar' => '',
        ],
        'media_attachments' => [
            [
                'type' => 'image',
                'url' => 'https://mastodon.social/media/img.jpg',
                'preview_url' => 'https://mastodon.social/media/img_small.jpg',
                'description' => 'A photo',
            ],
        ],
    ];

    $status = [
        'id' => '789',
        'content' => '<p>Reply text</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/789',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', $parent);

    expect($post['reply_to']['media'])->toHaveCount(1)
        ->and($post['reply_to']['media'][0]['type'])->toBe('image')
        ->and($post['reply_to']['media'][0]['url'])->toBe('https://mastodon.social/media/img.jpg')
        ->and($post['reply_to']['media'][0]['preview_url'])->toBe('https://mastodon.social/media/img_small.jpg')
        ->and($post['reply_to']['media'][0]['alt_text'])->toBe('A photo');
});

it('includes the parent author\'s own custom emoji in mastodon reply_to, separately from the main post emoji map', function () {
    $parent = [
        'url' => 'https://mastodon.social/@original/456',
        'content' => '<p>This is the parent post body</p>',
        'account' => [
            'display_name' => 'Original :wave:',
            'acct' => 'original',
            'avatar' => '',
            'emojis' => [
                ['shortcode' => 'wave', 'url' => 'https://mastodon.social/emoji/wave.png'],
            ],
        ],
    ];

    $status = [
        'id' => '789',
        'content' => '<p>Reply text</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/789',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => '', 'emojis' => []],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', $parent);

    expect($post['reply_to']['emojis'])->toBe(['wave' => 'https://mastodon.social/emoji/wave.png'])
        ->and($post['emojis'])->toBe([]);
});

it('falls back to acct when mastodon reply_to parent has no display_name', function () {
    $parent = [
        'url' => 'https://mastodon.social/@noname/1',
        'content' => '<p>body</p>',
        'account' => ['display_name' => '', 'acct' => 'noname', 'avatar' => ''],
    ];

    $status = [
        'id' => '2',
        'content' => '<p>reply</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/2',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', $parent);

    expect($post['reply_to']['author_name'])->toBe('noname');
});

it('does not double-append instance to federated mastodon reply_to author handle', function () {
    $parent = [
        'url' => 'https://remote.social/@user@remote.social/1',
        'content' => '<p>body</p>',
        'account' => ['display_name' => 'User', 'acct' => 'user@remote.social', 'avatar' => ''],
    ];

    $status = [
        'id' => '2',
        'content' => '<p>reply</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://myinstance.com/@me/2',
        'account' => ['display_name' => 'Me', 'acct' => 'me', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'myinstance.com', $parent);

    expect($post['reply_to']['author_handle'])->toBe('@user@remote.social');
});

it('sets mastodon reply_to original_url to empty string when parent url is non-http', function () {
    $parent = [
        'url' => 'javascript:alert(1)',
        'content' => '<p>body</p>',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
    ];

    $status = [
        'id' => '3',
        'content' => '<p>reply</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/3',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', $parent);

    expect($post['reply_to']['original_url'])->toBe('');
});

it('returns null reply_to when mastodon parentStatus is null', function () {
    $status = [
        'id' => '4',
        'content' => '<p>standalone post</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/4',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['reply_to'])->toBeNull();
});

it('includes author identity and url in bluesky reply_to', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/reply123',
            'record' => ['text' => 'reply text', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
        'reply' => [
            'parent' => [
                'uri' => 'at://did:plc:xyz/app.bsky.feed.post/parent456',
                'record' => ['text' => 'parent body text'],
                'author' => [
                    'displayName' => 'Bob',
                    'handle' => 'bob.bsky.social',
                    'avatar' => 'https://cdn.bsky.app/bob.jpg',
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['reply_to'])->toBe([
        'author_name' => 'Bob',
        'author_handle' => '@bob.bsky.social',
        'author_avatar' => 'https://cdn.bsky.app/bob.jpg',
        'original_url' => 'https://bsky.app/profile/bob.bsky.social/post/parent456',
        'body' => 'parent body text',
        'chip_mentions' => [],
        'cw_text' => null,
        'cw_is_author_level' => false,
        'cw_label_source' => null,
        'cw_category' => null,
        'cw_categories' => [],
        'sensitive_media' => false,
        'created_at' => null,
        'emojis' => [],
        'media' => [],
    ]);
});

it('includes the parent post\'s media in bluesky reply_to', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/reply123',
            'record' => ['text' => 'reply text', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
        'reply' => [
            'parent' => [
                'uri' => 'at://did:plc:xyz/app.bsky.feed.post/parent456',
                'record' => ['text' => 'look at this'],
                'author' => [
                    'displayName' => 'Bob',
                    'handle' => 'bob.bsky.social',
                    'avatar' => '',
                ],
                'embed' => [
                    '$type' => 'app.bsky.embed.images#view',
                    'images' => [
                        [
                            'fullsize' => 'https://cdn.bsky.app/img/feed_fullsize/plain/parent.jpg',
                            'thumb' => 'https://cdn.bsky.app/img/feed_thumbnail/plain/parent.jpg',
                            'alt' => 'A photo',
                        ],
                    ],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['reply_to']['media'])->toHaveCount(1)
        ->and($post['reply_to']['media'][0]['type'])->toBe('image')
        ->and($post['reply_to']['media'][0]['url'])->toBe('https://cdn.bsky.app/img/feed_fullsize/plain/parent.jpg')
        ->and($post['reply_to']['media'][0]['preview_url'])->toBe('https://cdn.bsky.app/img/feed_thumbnail/plain/parent.jpg')
        ->and($post['reply_to']['media'][0]['alt_text'])->toBe('A photo');
});

it('falls back to handle when bluesky reply_to parent has no displayName', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'reply', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
        'reply' => [
            'parent' => [
                'uri' => 'at://did:plc:xyz/app.bsky.feed.post/abc',
                'record' => ['text' => 'body'],
                'author' => ['displayName' => '', 'handle' => 'noname.bsky.social', 'avatar' => ''],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['reply_to']['author_name'])->toBe('noname.bsky.social');
});

it('normalises a bluesky video embed post', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/vid1',
            'record' => ['text' => '', 'createdAt' => '2024-01-15T12:00:00.000Z'],
            'author' => [
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/avatar.jpg',
            ],
            'embed' => [
                '$type' => 'app.bsky.embed.video#view',
                'cid' => 'bafytest123',
                'playlist' => 'https://video.bsky.app/watch/did:plc:abc/playlist.m3u8',
                'thumbnail' => 'https://video.bsky.app/watch/did:plc:abc/thumbnail.jpg',
                'alt' => 'A test video',
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['media'])->toHaveCount(1)
        ->and($post['media'][0]['type'])->toBe('video')
        ->and($post['media'][0]['url'])->toBe('https://video.bsky.app/watch/did:plc:abc/playlist.m3u8')
        ->and($post['media'][0]['preview_url'])->toBe('https://video.bsky.app/watch/did:plc:abc/thumbnail.jpg')
        ->and($post['media'][0]['alt_text'])->toBe('A test video');
});

it('normalises a bluesky video embed post with no thumbnail', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/vid2',
            'record' => ['text' => '', 'createdAt' => '2024-01-15T12:00:00.000Z'],
            'author' => [
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/avatar.jpg',
            ],
            'embed' => [
                '$type' => 'app.bsky.embed.video#view',
                'cid' => 'bafytest456',
                'playlist' => 'https://video.bsky.app/watch/did:plc:abc/playlist2.m3u8',
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['media'])->toHaveCount(1)
        ->and($post['media'][0]['type'])->toBe('video')
        ->and($post['media'][0]['url'])->toBe('https://video.bsky.app/watch/did:plc:abc/playlist2.m3u8')
        ->and($post['media'][0]['preview_url'])->toBeNull()
        ->and($post['media'][0]['alt_text'])->toBeNull();
});

it('returns null reply_to when bluesky parent has no record text', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'reply', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
        'reply' => [
            'parent' => [
                'uri' => 'at://did:plc:xyz/app.bsky.feed.post/abc',
                'record' => [],
                'author' => ['displayName' => 'Bob', 'handle' => 'bob.bsky.social', 'avatar' => ''],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['reply_to'])->toBeNull();
});

it('truncates a mastodon body that exceeds feed.body_limit', function () {
    config(['feed.body_limit' => 20]);
    $status = [
        'id' => '1',
        'content' => '<p>'.str_repeat('a', 30).'</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['body'])->toEndWith('…')
        ->and(mb_strlen($post['body']))->toBeLessThanOrEqual(21);
});

it('does not truncate a mastodon body within feed.body_limit', function () {
    config(['feed.body_limit' => 100]);
    $status = [
        'id' => '1',
        'content' => '<p>short body</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['body'])->toBe('short body');
});

it('truncates a bluesky body that exceeds feed.body_limit', function () {
    config(['feed.body_limit' => 20]);
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => str_repeat('b', 30), 'createdAt' => '2024-01-15T10:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['body'])->toEndWith('…')
        ->and(mb_strlen($post['body']))->toBeLessThanOrEqual(21);
});

it('does not truncate a bluesky body within feed.body_limit', function () {
    config(['feed.body_limit' => 100]);
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'short body', 'createdAt' => '2024-01-15T10:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['body'])->toBe('short body');
});

it('includes created_at in bluesky quoted_post when present', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'quoting', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Author', 'handle' => 'author.bsky.social', 'avatar' => ''],
            'embed' => [
                '$type' => 'app.bsky.embed.record#view',
                'record' => [
                    '$type' => 'app.bsky.embed.record#viewRecord',
                    'uri' => 'at://did:plc:xyz/app.bsky.feed.post/q1',
                    'author' => ['displayName' => 'Quoted', 'handle' => 'quoted.bsky.social', 'avatar' => ''],
                    'value' => ['text' => 'quoted text', 'createdAt' => '2024-01-14T09:00:00.000Z'],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['quoted_post']['created_at'])->toBe('2024-01-14T09:00:00.000Z');
});

it('includes created_at in bluesky reply_to when present', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'reply', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
        'reply' => [
            'parent' => [
                'uri' => 'at://did:plc:xyz/app.bsky.feed.post/parent1',
                'record' => ['text' => 'parent text', 'createdAt' => '2024-01-14T08:00:00.000Z'],
                'author' => ['displayName' => 'Bob', 'handle' => 'bob.bsky.social', 'avatar' => ''],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['reply_to']['created_at'])->toBe('2024-01-14T08:00:00.000Z');
});

it('includes created_at in mastodon reply_to when present', function () {
    $parent = [
        'url' => 'https://mastodon.social/@original/1',
        'content' => '<p>parent body</p>',
        'created_at' => '2024-01-14T07:00:00.000Z',
        'account' => ['display_name' => 'Original', 'acct' => 'original', 'avatar' => ''],
    ];

    $status = [
        'id' => '2',
        'content' => '<p>reply</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/2',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', $parent);

    expect($post['reply_to']['created_at'])->toBe('2024-01-14T07:00:00.000Z');
});

it('sets boosted_by_created_at for mastodon reblogs', function () {
    $status = [
        'id' => '999',
        'content' => '',
        'created_at' => '2024-01-15T12:00:00.000Z',
        'url' => 'https://mastodon.example/@booster/999',
        'account' => ['display_name' => 'Booster', 'acct' => 'booster', 'avatar' => ''],
        'media_attachments' => [],
        'reblog' => [
            'id' => '456',
            'content' => '<p>original</p>',
            'created_at' => '2024-01-14T10:00:00.000Z',
            'url' => 'https://mastodon.social/@original/456',
            'account' => ['display_name' => 'Original', 'acct' => 'original', 'avatar' => ''],
            'media_attachments' => [],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['boosted_by_created_at'])->toBe('2024-01-15T12:00:00.000Z');
});

it('sets boosted_by_created_at to null for non-reblog mastodon posts', function () {
    $status = [
        'id' => '1',
        'content' => '<p>hi</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['boosted_by_created_at'])->toBeNull();
});

it('sets boosted_by_created_at for bluesky reposts', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'reposted', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Author', 'handle' => 'author.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
        'reason' => [
            '$type' => 'app.bsky.feed.defs#reasonRepost',
            'by' => ['displayName' => 'Reposter', 'handle' => 'reposter.bsky.social'],
            'indexedAt' => '2024-01-15T13:00:00.000Z',
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['boosted_by_created_at'])->toBe('2024-01-15T13:00:00.000Z');
});

it('sets boosted_by_created_at to null for regular bluesky posts', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'regular', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'author' => ['displayName' => 'Author', 'handle' => 'author.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['boosted_by_created_at'])->toBeNull();
});

it('sets quoted_post from inline mastodon quote field', function () {
    $status = [
        'id' => '1',
        'content' => '<p>my comment</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'quote' => [
            'state' => 'accepted',
            'quoted_status' => [
                'id' => '99',
                'content' => '<p>the quoted post</p>',
                'created_at' => '2024-01-14T09:00:00.000Z',
                'url' => 'https://mastodon.social/@author/99',
                'account' => [
                    'display_name' => 'Quoted Author',
                    'acct' => 'author',
                    'avatar' => 'https://mastodon.social/avatars/author.jpg',
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['quoted_post'])->toBe([
        'author_name' => 'Quoted Author',
        'author_handle' => '@author@mastodon.social',
        'author_avatar' => 'https://mastodon.social/avatars/author.jpg',
        'original_url' => 'https://mastodon.social/@author/99',
        'body' => 'the quoted post',
        'chip_mentions' => [],
        'link_url' => null,
        'link_title' => null,
        'link_image' => null,
        'cw_text' => null,
        'cw_is_author_level' => false,
        'cw_label_source' => null,
        'cw_category' => null,
        'cw_categories' => [],
        'sensitive_media' => false,
        'created_at' => '2024-01-14T09:00:00.000Z',
        'emojis' => [],
        'media' => [],
    ]);
});

it('includes the quoted author\'s own custom emoji in mastodon quoted_post, separately from the main post emoji map', function () {
    $status = [
        'id' => '1',
        'content' => '<p>my comment</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => '', 'emojis' => []],
        'media_attachments' => [],
        'quote' => [
            'state' => 'accepted',
            'quoted_status' => [
                'id' => '99',
                'content' => '<p>the quoted post</p>',
                'created_at' => '2024-01-14T09:00:00.000Z',
                'url' => 'https://mastodon.social/@author/99',
                'account' => [
                    'display_name' => 'Quoted :tada:',
                    'acct' => 'author',
                    'avatar' => '',
                    'emojis' => [
                        ['shortcode' => 'tada', 'url' => 'https://mastodon.social/emoji/tada.png'],
                    ],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['quoted_post']['emojis'])->toBe(['tada' => 'https://mastodon.social/emoji/tada.png'])
        ->and($post['emojis'])->toBe([]);
});

it('sets quoted_post from pre-fetched quote status when no inline quote field', function () {
    $status = [
        'id' => '1',
        'content' => '<p>my comment</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'quote_id' => '99',
    ];

    $quoteStatus = [
        'id' => '99',
        'content' => '<p>the quoted post</p>',
        'created_at' => '2024-01-14T09:00:00.000Z',
        'url' => 'https://mastodon.social/@author/99',
        'account' => [
            'display_name' => 'Quoted Author',
            'acct' => 'author',
            'avatar' => 'https://mastodon.social/avatars/author.jpg',
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', quoteStatus: $quoteStatus);

    expect($post['quoted_post'])->toBe([
        'author_name' => 'Quoted Author',
        'author_handle' => '@author@mastodon.social',
        'author_avatar' => 'https://mastodon.social/avatars/author.jpg',
        'original_url' => 'https://mastodon.social/@author/99',
        'body' => 'the quoted post',
        'chip_mentions' => [],
        'link_url' => null,
        'link_title' => null,
        'link_image' => null,
        'cw_text' => null,
        'cw_is_author_level' => false,
        'cw_label_source' => null,
        'cw_category' => null,
        'cw_categories' => [],
        'sensitive_media' => false,
        'created_at' => '2024-01-14T09:00:00.000Z',
        'emojis' => [],
        'media' => [],
    ]);
});

it('prefers inline quote field over pre-fetched quote status', function () {
    $status = [
        'id' => '1',
        'content' => '<p>my comment</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'quote_id' => '99',
        'quote' => [
            'state' => 'accepted',
            'quoted_status' => [
                'id' => '99',
                'content' => '<p>inline quote body</p>',
                'created_at' => '2024-01-14T09:00:00.000Z',
                'url' => 'https://mastodon.social/@inline/99',
                'account' => ['display_name' => 'Inline Author', 'acct' => 'inline', 'avatar' => ''],
            ],
        ],
    ];

    $quoteStatus = [
        'id' => '99',
        'content' => '<p>fetched quote body</p>',
        'created_at' => '2024-01-14T09:00:00.000Z',
        'url' => 'https://mastodon.social/@fetched/99',
        'account' => ['display_name' => 'Fetched Author', 'acct' => 'fetched', 'avatar' => ''],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', quoteStatus: $quoteStatus);

    expect($post['quoted_post']['author_name'])->toBe('Inline Author');
});

it('sets quoted_post to null when mastodon 4.3 wrapper has null quoted_status (pending/rejected)', function () {
    $status = [
        'id' => '1',
        'content' => '<p>post quoting a pending approval</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'quote' => ['state' => 'pending', 'quoted_status' => null],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['quoted_post'])->toBeNull();
});

it('sets quoted_post to null when neither inline quote nor pre-fetched status is present', function () {
    $status = [
        'id' => '1',
        'content' => '<p>regular post</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['quoted_post'])->toBeNull();
});

it('does not double-append instance to federated mastodon quoted post author handle', function () {
    $status = [
        'id' => '1',
        'content' => '<p>quoting</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'quote' => [
            'state' => 'accepted',
            'quoted_status' => [
                'id' => '99',
                'content' => '<p>remote post</p>',
                'created_at' => '2024-01-14T09:00:00.000Z',
                'url' => 'https://remote.social/@remote@remote.social/99',
                'account' => [
                    'display_name' => 'Remote User',
                    'acct' => 'remote@remote.social',
                    'avatar' => '',
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['quoted_post']['author_handle'])->toBe('@remote@remote.social');
});

it('sets quoted_post from inline quote on a boosted mastodon status', function () {
    $status = [
        'id' => '999',
        'content' => '',
        'created_at' => '2024-01-15T12:00:00.000Z',
        'url' => 'https://mastodon.example/@booster/999',
        'account' => ['display_name' => 'Booster', 'acct' => 'booster', 'avatar' => ''],
        'media_attachments' => [],
        'reblog' => [
            'id' => '1',
            'content' => '<p>boosted quote post</p>',
            'created_at' => '2024-01-15T10:00:00.000Z',
            'url' => 'https://mastodon.social/@original/1',
            'account' => ['display_name' => 'Original', 'acct' => 'original', 'avatar' => ''],
            'media_attachments' => [],
            'quote' => [
                'state' => 'accepted',
                'quoted_status' => [
                    'id' => '99',
                    'content' => '<p>the quoted post</p>',
                    'created_at' => '2024-01-14T09:00:00.000Z',
                    'url' => 'https://mastodon.social/@quoted/99',
                    'account' => ['display_name' => 'Quoted Author', 'acct' => 'quoted', 'avatar' => ''],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['quoted_post']['author_name'])->toBe('Quoted Author');
});

it('strips bare domain urls with paths from bluesky post body', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => [
                'text' => 'Check out fosstodon.org/users/foo for more',
                '$type' => 'app.bsky.feed.post',
                'createdAt' => '2024-01-15T10:00:00.000Z',
            ],
            'author' => [
                'handle' => 'alice.bsky.social',
                'displayName' => 'Alice',
                'avatar' => '',
            ],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['body'])->toBe('Check out for more')
        ->and($post['link_url'])->toBe('https://fosstodon.org/users/foo');
});

it('does not strip version strings that resemble bare urls', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => [
                'text' => 'Upgraded to version 2.0/stable today',
                '$type' => 'app.bsky.feed.post',
                'createdAt' => '2024-01-15T10:00:00.000Z',
            ],
            'author' => [
                'handle' => 'alice.bsky.social',
                'displayName' => 'Alice',
                'avatar' => '',
            ],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['body'])->toBe('Upgraded to version 2.0/stable today')
        ->and($post['link_url'])->toBeNull();
});

it('strips both url types and extracts whichever appears first in text', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => [
                'text' => 'See https://example.com and also github.com/foo/bar for details',
                '$type' => 'app.bsky.feed.post',
                'createdAt' => '2024-01-15T10:00:00.000Z',
            ],
            'author' => [
                'handle' => 'alice.bsky.social',
                'displayName' => 'Alice',
                'avatar' => '',
            ],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['body'])->toBe('See and also for details')
        ->and($post['link_url'])->toBe('https://example.com');
});

it('extracts bare domain url when it appears before scheme url in text', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => [
                'text' => 'See github.com/foo/bar and also https://example.com for details',
                '$type' => 'app.bsky.feed.post',
                'createdAt' => '2024-01-15T10:00:00.000Z',
            ],
            'author' => [
                'handle' => 'alice.bsky.social',
                'displayName' => 'Alice',
                'avatar' => '',
            ],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['link_url'])->toBe('https://github.com/foo/bar');
});

it('extracts mastodon hashtags into hashtags array and strips them from body', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Loving the weather today #sunny #outdoors</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'tags' => [
            ['name' => 'sunny', 'url' => 'https://mastodon.example/tags/sunny'],
            ['name' => 'outdoors', 'url' => 'https://mastodon.example/tags/outdoors'],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['hashtags'])->toBe([
        ['tag' => 'sunny', 'url' => 'https://mastodon.example/tags/sunny'],
        ['tag' => 'outdoors', 'url' => 'https://mastodon.example/tags/outdoors'],
    ])->and($post['body'])->toBe('Loving the weather today');
});

it('returns empty hashtags array when mastodon post has no tags', function () {
    $status = [
        'id' => '1',
        'content' => '<p>hello world</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['hashtags'])->toBe([]);
});

it('extracts bluesky hashtags from post text and strips them from body', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => [
                'text' => 'Great hike today #hiking #nature',
                'facets' => blueskyTagFacets('Great hike today #hiking #nature'),
                '$type' => 'app.bsky.feed.post',
                'createdAt' => '2024-01-15T10:00:00.000Z',
            ],
            'author' => [
                'handle' => 'alice.bsky.social',
                'displayName' => 'Alice',
                'avatar' => '',
            ],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['hashtags'])->toBe([
        ['tag' => 'hiking', 'url' => 'https://bsky.app/search?q=%23hiking'],
        ['tag' => 'nature', 'url' => 'https://bsky.app/search?q=%23nature'],
    ])->and($post['body'])->toBe('Great hike today');
});

it('lowercases mastodon hashtags', function () {
    $status = [
        'id' => '1',
        'content' => '<p>post #FooBar</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'tags' => [['name' => 'FooBar', 'url' => 'https://mastodon.example/tags/FooBar']],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['hashtags'])->toBe([
        ['tag' => 'foobar', 'url' => 'https://mastodon.example/tags/foobar'],
    ])->and($post['body'])->toBe('post #FooBar');
});

it('falls back to bluesky-style hashtag urls when the mastodon host is empty', function () {
    $status = [
        'id' => '1',
        'content' => '<p>post #FooBar</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'tags' => [['name' => 'FooBar', 'url' => 'https://mastodon.example/tags/FooBar']],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, '');

    expect($post['hashtags'])->toBe([
        ['tag' => 'foobar', 'url' => 'https://bsky.app/search?q=%23foobar'],
    ]);
});

it('drops hashtags with an empty tag name', function () {
    $status = [
        'id' => '1',
        'content' => '<p>post #FooBar</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'tags' => [
            ['name' => 'FooBar', 'url' => 'https://mastodon.example/tags/FooBar'],
            ['name' => '', 'url' => 'https://mastodon.example/tags/'],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['hashtags'])->toBe([
        ['tag' => 'foobar', 'url' => 'https://mastodon.example/tags/foobar'],
    ]);
});

it('lowercases bluesky hashtags', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => [
                'text' => 'post #FooBar',
                'facets' => blueskyTagFacets('post #FooBar'),
                'createdAt' => '2024-01-15T10:00:00.000Z',
            ],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['hashtags'])->toBe([
        ['tag' => 'foobar', 'url' => 'https://bsky.app/search?q=%23foobar'],
    ])->and($post['body'])->toBe('post #FooBar');
});

it('strips bare domain urls with paths from mastodon post body', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Check out fosstodon.org/users/foo for more</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['body'])->toBe('Check out for more');
});

it('collapses blank lines left by stripping a hashtag-only paragraph', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Great post today</p><p>#hiking #nature</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'tags' => [
            ['name' => 'hiking', 'url' => 'https://mastodon.example/tags/hiking'],
            ['name' => 'nature', 'url' => 'https://mastodon.example/tags/nature'],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['body'])->toBe('Great post today');
});

/**
 * The facets Bluesky's own clients attach to the hashtags in a post.
 *
 * @return array<int, array{index: array{byteStart: int, byteEnd: int}, features: array<int, array{'$type': string, tag: string}>}>
 */
function blueskyTagFacets(string $text): array
{
    preg_match_all('/#(\w+)/', $text, $matches, PREG_OFFSET_CAPTURE);

    return array_map(fn (array $match, array $tag) => [
        'index' => ['byteStart' => $match[1], 'byteEnd' => $match[1] + strlen($match[0])],
        'features' => [['$type' => 'app.bsky.richtext.facet#tag', 'tag' => $tag[0]]],
    ], $matches[0], $matches[1]);
}

dataset('hashtags in post text', [
    'mid-sentence' => ['Help me learn to play the #theremin? I got one!', 'Help me learn to play the #theremin? I got one!'],
    'opening a sentence' => ['#Theremin players, help!', '#Theremin players, help!'],
    'last word of an unfinished sentence' => ["I'm learning the #theremin", "I'm learning the #theremin"],
    'last word of a finished sentence' => ["I'm learning the #theremin.", "I'm learning the #theremin."],
    'inline and trailing' => ['My #theremin is here. #music #synths', 'My #theremin is here.'],
    'run at the end' => ['Lovely day #sunny #outdoors', 'Lovely day'],
    'single tag after the final sentence' => ['Is it sunny? #weather', 'Is it sunny?'],
    'single tag after a quoted sentence' => ['She said "hello." #greetings', 'She said "hello."'],
    'line of tags between paragraphs' => ["First\n#one #two\nLast", "First\n\nLast"],
    'nothing but tags' => ['#one #two', ''],
]);

it('only strips label hashtags from a mastodon body', function (string $text, string $expected) {
    preg_match_all('/#(\w+)/', $text, $matches);
    $content = preg_replace('/#(\w+)/', '<a href="https://mastodon.example/tags/$1" class="mention hashtag" rel="tag">#<span>$1</span></a>', $text);

    $post = (new PostNormalizer)->fromMastodon([
        'id' => '1',
        'content' => '<p>'.str_replace("\n", '<br>', $content).'</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'tags' => array_map(fn (string $name) => ['name' => $name], $matches[1]),
    ], 'mastodon.example');

    expect($post['body'])->toBe($expected);
})->with('hashtags in post text');

it('only strips label hashtags from a bluesky body', function (string $text, string $expected) {
    $post = (new PostNormalizer)->fromBluesky([
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => $text, 'createdAt' => '2024-01-15T10:00:00.000Z', 'facets' => blueskyTagFacets($text)],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
    ]);

    expect($post['body'])->toBe($expected);
})->with('hashtags in post text');

it('keeps every hashtag in mastodon reply and quote boxes, which have no pills', function () {
    $status = [
        'id' => '1',
        'content' => '<p>I play the #theremin. #music #synths</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'tags' => [['name' => 'theremin'], ['name' => 'music'], ['name' => 'synths']],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', $status, '', $status);

    expect($post['body'])->toBe('I play the #theremin.')
        ->and($post['reply_to']['body'])->toBe('I play the #theremin. #music #synths')
        ->and($post['quoted_post']['body'])->toBe('I play the #theremin. #music #synths');
});

it('only treats text as a bluesky hashtag when bluesky marks it as one', function () {
    $text = 'See https://example.com/#about. #foo-bar #1';
    $tagStart = strpos($text, '#foo-bar');

    $post = (new PostNormalizer)->fromBluesky([
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => [
                'text' => $text,
                'createdAt' => '2024-01-15T10:00:00.000Z',
                'facets' => [[
                    'index' => ['byteStart' => $tagStart, 'byteEnd' => $tagStart + strlen('#foo-bar')],
                    'features' => [['$type' => 'app.bsky.richtext.facet#tag', 'tag' => 'foo-bar']],
                ]],
            ],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
    ]);

    expect(array_column($post['hashtags'], 'tag'))->toBe(['foo-bar'])
        ->and($post['body'])->toBe('See #foo-bar #1');
});

it('strips label hashtags on either side of a trailing mastodon mention', function (string $text) {
    $post = (new PostNormalizer)->fromMastodon([
        'id' => '1',
        'content' => "<p>{$text}</p>",
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'mentions' => [['username' => 'bob', 'acct' => 'bob@other.example', 'url' => 'https://other.example/@bob']],
        'tags' => [['name' => 'sunny'], ['name' => 'outdoors']],
    ], 'mastodon.example');

    expect($post['body'])->toBe('Lovely day')
        ->and($post['chip_mentions'])->toHaveCount(1);
})->with([
    'before the mention' => ['Lovely day #sunny #outdoors @bob'],
    'after the mention' => ['Lovely day @bob #sunny #outdoors'],
]);

it('ignores malformed bluesky hashtag facets', function (mixed $tag) {
    $post = (new PostNormalizer)->fromBluesky([
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => [
                'text' => 'Hello',
                'createdAt' => '2024-01-15T10:00:00.000Z',
                'facets' => [['features' => [['$type' => 'app.bsky.richtext.facet#tag', 'tag' => $tag]]]],
            ],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => ''],
            'embed' => null,
        ],
    ]);

    expect($post['hashtags'])->toBe([])
        ->and($post['body'])->toBe('Hello');
})->with([
    'array' => [['sunny']],
    'null' => [null],
    'empty string' => [''],
]);

it('keeps a label in the text when it has no pill', function () {
    $post = (new PostNormalizer)->fromMastodon([
        'id' => '1',
        'content' => '<p>We did it. #1</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'tags' => [],
    ], 'mastodon.example');

    expect($post['hashtags'])->toBe([])
        ->and($post['body'])->toBe('We did it. #1');
});

it('sets cw_text from mastodon spoiler_text', function () {
    $status = [
        'id' => '1',
        'content' => '<p>hidden body</p>',
        'created_at' => '2024-01-01T00:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'spoiler_text' => 'CW: politics',
        'sensitive' => false,
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => 'https://mastodon.example/av.jpg'],
        'media_attachments' => [],
        'emojis' => [],
        'card' => null,
        'quote' => null,
        'quote_id' => null,
        'tags' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['cw_text'])->toBe('CW: politics')
        ->and($post['sensitive_media'])->toBeFalse();
});

it('sets cw_text to null when mastodon spoiler_text is empty', function () {
    $status = [
        'id' => '2',
        'content' => '<p>normal post</p>',
        'created_at' => '2024-01-01T00:00:00.000Z',
        'url' => 'https://mastodon.example/@user/2',
        'spoiler_text' => '',
        'sensitive' => false,
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => 'https://mastodon.example/av.jpg'],
        'media_attachments' => [],
        'emojis' => [],
        'card' => null,
        'quote' => null,
        'quote_id' => null,
        'tags' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['cw_text'])->toBeNull();
});

it('sets sensitive_media from mastodon sensitive flag', function () {
    $status = [
        'id' => '3',
        'content' => '',
        'created_at' => '2024-01-01T00:00:00.000Z',
        'url' => 'https://mastodon.example/@user/3',
        'spoiler_text' => '',
        'sensitive' => true,
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => 'https://mastodon.example/av.jpg'],
        'media_attachments' => [],
        'emojis' => [],
        'card' => null,
        'quote' => null,
        'quote_id' => null,
        'tags' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['sensitive_media'])->toBeTrue();
});

it('sets cw_text from bluesky adult content label', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => [
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/avatar.jpg',
            ],
            'labels' => [['val' => 'sexual']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBe('Adult content')
        ->and($post['sensitive_media'])->toBeTrue();
});

it('sets cw_text from bluesky graphic-media label', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => [
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/avatar.jpg',
            ],
            'labels' => [['val' => 'graphic-media']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBe('Graphic media')
        ->and($post['sensitive_media'])->toBeTrue();
});

it('sets cw_text to null when bluesky has no labels', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => [
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/avatar.jpg',
            ],
            'labels' => [],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBeNull()
        ->and($post['sensitive_media'])->toBeFalse();
});

it('maps bluesky nudity label to Adult content', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'nudity']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBe('Adult content')
        ->and($post['sensitive_media'])->toBeTrue();
});

it('maps bluesky porn label to Adult content', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'porn']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBe('Adult content')
        ->and($post['sensitive_media'])->toBeTrue();
});

it('maps bluesky gore label to Graphic media', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'gore']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBe('Graphic media')
        ->and($post['sensitive_media'])->toBeTrue();
});

it('falls back to raw label value for unknown bluesky content labels', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'custom-warning']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBe('custom-warning')
        ->and($post['sensitive_media'])->toBeFalse();
});

it('maps bluesky rude label to rude content', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'rude']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBe('rude content');
});

it('maps bluesky threat label to threatening content', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'threat']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBe('threatening content');
});

it('maps bluesky spam label to spam', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'spam']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBe('spam');
});

it('falls back to raw label value for unknown bluesky labels', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'custom-warning']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBe('custom-warning');
});

it('ignores AT Protocol system labels prefixed with ! and does not show a CW overlay', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => [
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/av.jpg',
                'labels' => [['val' => '!no-unauthenticated']],
            ],
            'labels' => [],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBeNull()
        ->and($post['sensitive_media'])->toBeFalse();
});

it('sets cw_text from bluesky author profile label when post has no labels', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => [
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/av.jpg',
                'labels' => [['val' => 'porn']],
            ],
            'labels' => [],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBe('Adult content')
        ->and($post['cw_is_author_level'])->toBeTrue()
        ->and($post['sensitive_media'])->toBeTrue();
});

it('merges bluesky post-level and author-level labels for combined classification', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => [
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/av.jpg',
                'labels' => [['val' => 'porn']],
            ],
            'labels' => [['val' => 'porn']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBe('Adult content')
        ->and($post['cw_is_author_level'])->toBeFalse()
        ->and($post['sensitive_media'])->toBeTrue();
});

it('sets cw_is_author_level false when only post-level labels trigger the cw', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => [
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/av.jpg',
                'labels' => [],
            ],
            'labels' => [['val' => 'gore']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_text'])->toBe('Graphic media')
        ->and($post['cw_is_author_level'])->toBeFalse();
});

it('chips a single leading mastodon mention without stripping it from the body', function () {
    $status = [
        'id' => '1',
        'content' => '<p>@alice thanks for the boost</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'mentions' => [
            ['id' => '2', 'username' => 'alice', 'url' => 'https://mastodon.example/@alice', 'acct' => 'alice'],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['body'])->toBe('@alice thanks for the boost')
        ->and($post['chip_mentions'])->toHaveCount(1)
        ->and($post['chip_mentions'][0]['handle'])->toBe('@alice');
});

it('detects cross-instance mastodon mentions rendered with bare username, not full acct', function () {
    // Mastodon's HTML only ever shows the bare local username in the body
    // ("@alice"), never the full acct ("@alice@remote.example") — only the
    // anchor's href carries the host. A real-world multi-mention reply with
    // entirely remote mentions, matching the structure of a genuine post that
    // previously failed to classify any of its mentions.
    $status = [
        'id' => '1',
        'content' => '<p><span class="h-card"><a href="https://remote.example/@alice" class="u-url mention">@<span>alice</span></a></span> <span class="h-card"><a href="https://other.example/@bob" class="u-url mention">@<span>bob</span></a></span> Sounds like you took a similar path to me.</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'in_reply_to_id' => '0',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'mentions' => [
            ['id' => '2', 'username' => 'alice', 'acct' => 'alice@remote.example', 'url' => 'https://remote.example/@alice'],
            ['id' => '3', 'username' => 'bob', 'acct' => 'bob@other.example', 'url' => 'https://other.example/@bob'],
        ],
    ];
    $parentStatus = ['account' => ['acct' => 'alice@remote.example', 'avatar' => '', 'display_name' => 'Alice'], 'url' => 'x', 'content' => '<p>orig</p>', 'created_at' => null];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', $parentStatus);

    expect($post['body'])->toBe('@alice Sounds like you took a similar path to me.')
        ->and($post['chip_mentions'])->toHaveCount(1)
        ->and($post['chip_mentions'][0]['handle'])->toBe('@bob@other.example');
});

it('strips a trailing mastodon mention to a chip', function () {
    $status = [
        'id' => '1',
        'content' => '<p>check this out @alice</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'mentions' => [
            ['id' => '2', 'username' => 'alice', 'url' => 'https://mastodon.example/@alice', 'acct' => 'alice'],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['body'])->toBe('check this out')
        ->and($post['chip_mentions'])->toHaveCount(1)
        ->and($post['chip_mentions'][0]['handle'])->toBe('@alice')
        ->and($post['chip_mentions'][0]['display_name'])->toBe('@alice')
        ->and($post['chip_mentions'][0]['avatar'])->toBe('')
        ->and($post['chip_mentions'][0]['profile_url'])->toBe('https://mastodon.example/@alice');
});

it('strips a leading mastodon mention that matches the reply origin to a chip', function () {
    $parentStatus = [
        'account' => ['display_name' => 'Alice', 'acct' => 'alice', 'avatar' => ''],
        'url' => 'https://mastodon.example/@alice/0',
        'content' => '<p>original</p>',
        'created_at' => '2024-01-15T09:00:00.000Z',
    ];
    $status = [
        'id' => '1',
        'content' => '<p>@alice no thanks</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'in_reply_to_id' => '0',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'mentions' => [
            ['id' => '2', 'username' => 'alice', 'url' => 'https://mastodon.example/@alice', 'acct' => 'alice'],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', $parentStatus);

    expect($post['body'])->toBe('no thanks')
        ->and($post['chip_mentions'])->toHaveCount(1)
        ->and($post['chip_mentions'][0]['handle'])->toBe('@alice');
});

it('returns no chip_mentions when mentions are absent', function () {
    $status = [
        'id' => '1',
        'content' => '<p>hello world</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['chip_mentions'])->toBe([]);
});

it('strips a trailing mention from a mastodon reply_to body to a chip', function () {
    $parentStatus = [
        'account' => ['display_name' => 'Alice', 'acct' => 'alice', 'avatar' => ''],
        'url' => 'https://mastodon.example/@alice/0',
        'content' => '<p>hello @bob</p>',
        'created_at' => '2024-01-15T09:00:00.000Z',
        'mentions' => [
            ['id' => '3', 'username' => 'bob', 'url' => 'https://mastodon.example/@bob', 'acct' => 'bob'],
        ],
    ];
    $status = [
        'id' => '1',
        'content' => '<p>reply</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'in_reply_to_id' => '0',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'mentions' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', $parentStatus);

    expect($post['reply_to']['body'])->toBe('hello')
        ->and($post['reply_to']['chip_mentions'])->toHaveCount(1)
        ->and($post['reply_to']['chip_mentions'][0]['handle'])->toBe('@bob');
});

it('chips a single leading bluesky mention without stripping it from the body', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:user/app.bsky.feed.post/1',
            'author' => ['handle' => 'user.bsky.social', 'displayName' => 'User'],
            'record' => [
                'text' => '@alice.bsky.social thanks for the boost',
                'createdAt' => '2024-01-15T10:00:00.000Z',
                'facets' => [
                    [
                        'index' => ['byteStart' => 0, 'byteEnd' => 18],
                        'features' => [['$type' => 'app.bsky.richtext.facet#mention', 'did' => 'did:plc:alice']],
                    ],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['body'])->toBe('@alice.bsky.social thanks for the boost')
        ->and($post['chip_mentions'])->toHaveCount(1);
});

it('chips a mid-text bluesky mention without stripping it from the body', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:user/app.bsky.feed.post/1',
            'author' => ['handle' => 'user.bsky.social', 'displayName' => 'User'],
            'record' => [
                'text' => 'thanks @alice.bsky.social for the boost',
                'createdAt' => '2024-01-15T10:00:00.000Z',
                'facets' => [
                    [
                        'index' => ['byteStart' => 7, 'byteEnd' => 25],
                        'features' => [['$type' => 'app.bsky.richtext.facet#mention', 'did' => 'did:plc:alice']],
                    ],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['body'])->toBe('thanks @alice.bsky.social for the boost')
        ->and($post['chip_mentions'])->toHaveCount(1);
});

it('strips a trailing bluesky mention to a chip', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:user/app.bsky.feed.post/1',
            'author' => ['handle' => 'user.bsky.social', 'displayName' => 'User'],
            'record' => [
                'text' => 'check this out @alice.bsky.social',
                'createdAt' => '2024-01-15T10:00:00.000Z',
                'facets' => [
                    [
                        'index' => ['byteStart' => 15, 'byteEnd' => 34],
                        'features' => [['$type' => 'app.bsky.richtext.facet#mention', 'did' => 'did:plc:alice']],
                    ],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['body'])->toBe('check this out')
        ->and($post['chip_mentions'])->toHaveCount(1)
        ->and($post['chip_mentions'][0]['handle'])->toBe('')
        ->and($post['chip_mentions'][0]['profile_url'])->toBe('did:plc:alice');
});

it('keeps bluesky mention byte offsets correct when a multibyte character precedes a stripped hashtag', function () {
    // '🎉' is 4 bytes in UTF-8. If hashtag-stripping ran before mention classification,
    // the #test hashtag's removal would shift byte offsets for anything after it,
    // corrupting the mention's byteStart/byteEnd and stripping the wrong text.
    $text = "🎉\n#test\ncheck this out @alice.bsky.social";
    $mentionByteStart = strlen("🎉\n#test\ncheck this out ");
    $mentionByteEnd = $mentionByteStart + strlen('@alice.bsky.social');

    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:user/app.bsky.feed.post/1',
            'author' => ['handle' => 'user.bsky.social', 'displayName' => 'User'],
            'record' => [
                'text' => $text,
                'createdAt' => '2024-01-15T10:00:00.000Z',
                'facets' => [
                    ...blueskyTagFacets($text),
                    [
                        'index' => ['byteStart' => $mentionByteStart, 'byteEnd' => $mentionByteEnd],
                        'features' => [['$type' => 'app.bsky.richtext.facet#mention', 'did' => 'did:plc:alice']],
                    ],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['body'])->toBe("🎉\n\ncheck this out")
        ->and($post['chip_mentions'])->toHaveCount(1)
        ->and($post['chip_mentions'][0]['profile_url'])->toBe('did:plc:alice');
});

it('returns no chip_mentions when bluesky facets are absent', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:user/app.bsky.feed.post/1',
            'author' => ['handle' => 'user.bsky.social', 'displayName' => 'User'],
            'record' => ['text' => 'hello world', 'createdAt' => '2024-01-15T10:00:00.000Z'],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['chip_mentions'])->toBe([]);
});

it('strips a trailing mention from a bluesky reply_to body to a chip', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:user/app.bsky.feed.post/1',
            'author' => ['handle' => 'user.bsky.social', 'displayName' => 'User'],
            'record' => ['text' => 'reply', 'createdAt' => '2024-01-15T11:00:00.000Z'],
        ],
        'reply' => [
            'parent' => [
                'uri' => 'at://did:plc:alice/app.bsky.feed.post/0',
                'author' => ['handle' => 'alice.bsky.social', 'displayName' => 'Alice', 'did' => 'did:plc:alice'],
                'record' => [
                    'text' => 'hello @bob.bsky.social',
                    'createdAt' => '2024-01-15T10:00:00.000Z',
                    'facets' => [
                        [
                            'index' => ['byteStart' => 6, 'byteEnd' => 23],
                            'features' => [['$type' => 'app.bsky.richtext.facet#mention', 'did' => 'did:plc:bob']],
                        ],
                    ],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['reply_to']['body'])->toBe('hello')
        ->and($post['reply_to']['chip_mentions'])->toHaveCount(1)
        ->and($post['reply_to']['chip_mentions'][0]['profile_url'])->toBe('did:plc:bob');
});

it('includes source_instance from the mastodon host', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Hello</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://social.example/@alice/1',
        'account' => ['display_name' => 'Alice', 'acct' => 'alice', 'avatar' => '', 'header' => '', 'emojis' => []],
        'media_attachments' => [], 'tags' => [], 'mentions' => [], 'emojis' => [],
        'sensitive' => false, 'spoiler_text' => '', 'card' => null, 'reblog' => null,
    ];

    $result = (new PostNormalizer)->fromMastodon($status, 'social.example');

    expect($result['source_instance'])->toBe('social.example');
});

it('sets source_instance to null for bluesky posts', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:1/app.bsky.feed.post/abc',
            'record' => ['$type' => 'app.bsky.feed.post', 'text' => 'Hello', 'createdAt' => '2024-01-15T10:00:00.000Z'],
            'author' => ['did' => 'did:plc:1', 'handle' => 'alice.test', 'displayName' => 'Alice', 'avatar' => ''],
            'indexedAt' => '2024-01-15T10:00:00.000Z',
        ],
    ];

    $result = (new PostNormalizer)->fromBluesky($feedPost);

    expect($result['source_instance'])->toBeNull();
});

it('sets cw_label_source to self when author label src matches author did', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => [
                'did' => 'did:plc:authorabc',
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/av.jpg',
                'labels' => [['val' => 'porn', 'src' => 'did:plc:authorabc']],
            ],
            'labels' => [],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_label_source'])->toBe('self')
        ->and($post['cw_is_author_level'])->toBeTrue();
});

it('sets cw_label_source to external when author label src does not match author did', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => [
                'did' => 'did:plc:authorabc',
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/av.jpg',
                'labels' => [['val' => 'rude', 'src' => 'did:plc:ar7c4by46qjdydhdevvrndac']],
            ],
            'labels' => [],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_label_source'])->toBe('external')
        ->and($post['cw_is_author_level'])->toBeTrue();
});

it('sets cw_label_source to external when any author label has a different src', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => [
                'did' => 'did:plc:authorabc',
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/av.jpg',
                'labels' => [
                    ['val' => 'porn', 'src' => 'did:plc:authorabc'],
                    ['val' => 'rude', 'src' => 'did:plc:ar7c4by46qjdydhdevvrndac'],
                ],
            ],
            'labels' => [],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_label_source'])->toBe('external');
});

it('sets cw_label_source to self when cw is post-level with self-applied label', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => [
                'did' => 'did:plc:authorabc',
                'displayName' => 'Alice',
                'handle' => 'alice.bsky.social',
                'avatar' => 'https://cdn.bsky.app/av.jpg',
                'labels' => [],
            ],
            'labels' => [['val' => 'gore', 'src' => 'did:plc:authorabc']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_label_source'])->toBe('self')
        ->and($post['cw_is_author_level'])->toBeFalse();
});

it('sets cw_label_source to self for mastodon posts with spoiler_text', function () {
    $status = [
        'id' => '123',
        'url' => 'https://mastodon.social/@alice/123',
        'content' => '<p>hello</p>',
        'spoiler_text' => 'CW: politics',
        'created_at' => '2024-01-01T00:00:00.000Z',
        'account' => [
            'display_name' => 'Alice',
            'acct' => 'alice@mastodon.social',
            'avatar' => 'https://example.com/av.jpg',
            'header' => null,
            'emojis' => [],
        ],
        'media_attachments' => [],
        'tags' => [],
        'mentions' => [],
        'reblog' => null,
        'in_reply_to_id' => null,
        'sensitive' => false,
        'emojis' => [],
        'card' => null,
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.social');

    expect($post['cw_label_source'])->toBe('self');
});

it('normalises a mastodon poll', function () {
    $status = [
        'id' => '555',
        'content' => '<p>Best editor?</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/555',
        'account' => [
            'display_name' => 'Test User',
            'acct' => 'user',
            'avatar' => 'https://mastodon.example/avatars/original/user.jpg',
        ],
        'poll' => [
            'id' => '12345',
            'expires_at' => '2024-01-16T10:00:00.000Z',
            'expired' => false,
            'multiple' => false,
            'votes_count' => 30,
            'options' => [
                ['title' => 'Vim', 'votes_count' => 20],
                ['title' => 'Emacs', 'votes_count' => 10],
            ],
            'voted' => false,
            'own_votes' => [],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['poll'])->toBe([
        'id' => '12345',
        'expires_at' => '2024-01-16T10:00:00.000Z',
        'expired' => false,
        'multiple' => false,
        'votes_count' => 30,
        'options' => [
            ['title' => 'Vim', 'votes_count' => 20],
            ['title' => 'Emacs', 'votes_count' => 10],
        ],
        'voted' => false,
        'own_votes' => [],
    ]);
});

it('sets poll to null when a mastodon status has no poll', function () {
    $status = [
        'id' => '556',
        'content' => '<p>No poll here</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/556',
        'account' => [
            'display_name' => 'Test User',
            'acct' => 'user',
            'avatar' => 'https://mastodon.example/avatars/original/user.jpg',
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['poll'])->toBeNull();
});

it('normalises an expired multiple-choice mastodon poll with own votes', function () {
    $status = [
        'id' => '557',
        'content' => '<p>Pick your toppings</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/557',
        'account' => [
            'display_name' => 'Test User',
            'acct' => 'user',
            'avatar' => 'https://mastodon.example/avatars/original/user.jpg',
        ],
        'poll' => [
            'id' => '999',
            'expires_at' => '2024-01-14T10:00:00.000Z',
            'expired' => true,
            'multiple' => true,
            'votes_count' => 5,
            'options' => [
                ['title' => 'Cheese', 'votes_count' => 3],
                ['title' => 'Pepperoni', 'votes_count' => 2],
            ],
            'voted' => true,
            'own_votes' => [0, 1],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['poll']['expired'])->toBeTrue()
        ->and($post['poll']['multiple'])->toBeTrue()
        ->and($post['poll']['voted'])->toBeTrue()
        ->and($post['poll']['own_votes'])->toBe([0, 1]);
});

it('sets poll to null for a bluesky post', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => [
                'text' => 'hello bluesky',
                'createdAt' => '2024-01-15T10:00:00.000Z',
            ],
            'author' => [
                'did' => 'did:plc:abc',
                'handle' => 'user.bsky.social',
                'displayName' => 'Test User',
                'avatar' => 'https://example.com/avatar.jpg',
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post)->not->toHaveKey('poll');
});

it('gracefully degrades a malformed mastodon poll payload missing fields', function () {
    $status = [
        'id' => '558',
        'content' => '<p>Malformed poll</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/558',
        'account' => [
            'display_name' => 'Test User',
            'acct' => 'user',
            'avatar' => 'https://mastodon.example/avatars/original/user.jpg',
        ],
        'poll' => [
            'id' => '111',
            // expires_at, expired, multiple, votes_count, voted, own_votes all missing.
            'options' => [
                ['title' => 'Only option missing votes_count'],
                ['votes_count' => 4],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['poll'])->toBe([
        'id' => '111',
        'expires_at' => null,
        'expired' => false,
        'multiple' => false,
        'votes_count' => 0,
        'options' => [
            ['title' => 'Only option missing votes_count', 'votes_count' => 0],
            ['title' => '', 'votes_count' => 4],
        ],
        'voted' => false,
        'own_votes' => [],
    ]);
});

it('gracefully degrades a mastodon poll payload missing options entirely', function () {
    $status = [
        'id' => '559',
        'content' => '<p>Poll missing options</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/559',
        'account' => [
            'display_name' => 'Test User',
            'acct' => 'user',
            'avatar' => 'https://mastodon.example/avatars/original/user.jpg',
        ],
        'poll' => [
            'id' => '222',
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['poll']['options'])->toBe([]);
});

it('preserves an explicit null votes_count for hidden per-option poll results', function () {
    $status = [
        'id' => '560',
        'content' => '<p>Pick one</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/560',
        'account' => [
            'display_name' => 'Test User',
            'acct' => 'user',
            'avatar' => 'https://mastodon.example/avatars/original/user.jpg',
        ],
        'poll' => [
            'id' => '333',
            'expires_at' => '2024-01-16T10:00:00.000Z',
            'expired' => false,
            'multiple' => true,
            'votes_count' => 4,
            'options' => [
                ['title' => 'Vim', 'votes_count' => null],
                ['title' => 'Emacs', 'votes_count' => 4],
            ],
            'voted' => false,
            'own_votes' => [],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['poll']['options'][0]['votes_count'])->toBeNull()
        ->and($post['poll']['options'][1]['votes_count'])->toBe(4);
});

it('defaults poll id to an empty string rather than null when missing', function () {
    $status = [
        'id' => '561',
        'content' => '<p>Poll with no id</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/561',
        'account' => [
            'display_name' => 'Test User',
            'acct' => 'user',
            'avatar' => 'https://mastodon.example/avatars/original/user.jpg',
        ],
        'poll' => [
            'options' => [
                ['title' => 'Yes', 'votes_count' => 1],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['poll']['id'])->toBe('');
});

it('does not throw when a mastodon poll options payload is malformed (non-array options, non-array entries)', function () {
    $statusWithStringOptions = [
        'id' => '562',
        'content' => '<p>Options is a string</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/562',
        'account' => [
            'display_name' => 'Test User',
            'acct' => 'user',
            'avatar' => 'https://mastodon.example/avatars/original/user.jpg',
        ],
        'poll' => [
            'id' => '444',
            'options' => 'not-an-array',
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($statusWithStringOptions, 'mastodon.example');

    expect($post['poll']['options'])->toBe([]);

    $statusWithMixedEntries = [
        'id' => '563',
        'content' => '<p>Options has a non-array entry</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/563',
        'account' => [
            'display_name' => 'Test User',
            'acct' => 'user',
            'avatar' => 'https://mastodon.example/avatars/original/user.jpg',
        ],
        'poll' => [
            'id' => '555',
            'options' => [
                ['title' => 'Valid', 'votes_count' => 2],
                'not-an-array-entry',
                null,
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($statusWithMixedEntries, 'mastodon.example');

    expect($post['poll']['options'])->toBe([
        ['title' => 'Valid', 'votes_count' => 2],
    ]);
});

it('logs a warning when a mastodon poll payload has non-array options', function () {
    Log::shouldReceive('warning')
        ->once()
        ->with('Mastodon poll payload has non-array options', Mockery::on(function (array $context) {
            return $context['poll_id'] === '444' && $context['options_type'] === 'string';
        }));

    $status = [
        'id' => '564',
        'content' => '<p>Options is a string</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/564',
        'account' => [
            'display_name' => 'Test User',
            'acct' => 'user',
            'avatar' => 'https://mastodon.example/avatars/original/user.jpg',
        ],
        'poll' => [
            'id' => '444',
            'options' => 'not-an-array',
        ],
    ];

    (new PostNormalizer)->fromMastodon($status, 'mastodon.example');
});

it('logs a warning for each non-array entry in a mastodon poll options list', function () {
    Log::shouldReceive('warning')
        ->twice()
        ->with('Mastodon poll option entry is not an array', Mockery::on(function (array $context) {
            return $context['poll_id'] === '555' && in_array($context['entry_type'], ['string', 'null'], true);
        }));

    $status = [
        'id' => '565',
        'content' => '<p>Options has non-array entries</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/565',
        'account' => [
            'display_name' => 'Test User',
            'acct' => 'user',
            'avatar' => 'https://mastodon.example/avatars/original/user.jpg',
        ],
        'poll' => [
            'id' => '555',
            'options' => [
                ['title' => 'Valid', 'votes_count' => 2],
                'not-an-array-entry',
                null,
            ],
        ],
    ];

    (new PostNormalizer)->fromMastodon($status, 'mastodon.example');
});

it('sets cw_category to adult for bluesky adult content labels', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'sexual']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_category'])->toBe('adult');
});

it('sets cw_category to graphic for bluesky graphic media labels', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'gore']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_category'])->toBe('graphic');
});

it('sets cw_category to generic for bluesky moderation labels', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'rude']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_category'])->toBe('generic');
});

it('sets cw_category to safety for bluesky threat, intolerant, and self-harm labels', function (string $label) {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => $label]],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_category'])->toBe('safety');
})->with(['threat', 'intolerant', 'self-harm']);

it('sets cw_category to generic for unknown bluesky labels', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'custom-warning']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_category'])->toBe('generic');
});

it('sets cw_category to null when bluesky has no labels', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_category'])->toBeNull();
});

it('includes every touched category in cw_categories for a multi-label bluesky post', function () {
    // 'porn' (adult) + 'self-harm' (safety) — cw_category (display) priority-picks
    // 'adult' alone, but cw_categories must retain 'safety' too so a whitelist covering
    // only 'adult' can't silently also suppress the unrelated safety warning.
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'porn'], ['val' => 'self-harm']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_category'])->toBe('adult')
        ->and($post['cw_categories'])->toEqualCanonicalizing(['adult', 'safety']);
});

it('sets cw_categories to a single-element array for a single-label bluesky post', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [['val' => 'gore']],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_categories'])->toBe(['graphic']);
});

it('sets cw_categories to an empty array when bluesky has no labels', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:abc/app.bsky.feed.post/xyz',
            'record' => ['text' => 'some text', 'createdAt' => '2024-01-01T00:00:00.000Z'],
            'author' => ['displayName' => 'Alice', 'handle' => 'alice.bsky.social', 'avatar' => 'https://cdn.bsky.app/av.jpg'],
            'labels' => [],
            'embed' => null,
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['cw_categories'])->toBe([]);
});

it('sets cw_category to generic for mastodon spoiler_text', function () {
    $status = [
        'id' => '1',
        'content' => '<p>hello</p>',
        'created_at' => '2024-01-01T00:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'spoiler_text' => 'CW: politics',
        'sensitive' => false,
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => 'https://mastodon.example/av.jpg'],
        'media_attachments' => [],
        'emojis' => [],
        'card' => null,
        'quote' => null,
        'quote_id' => null,
        'tags' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['cw_category'])->toBe('generic')
        ->and($post['cw_categories'])->toBe(['generic']);
});

it('sets cw_category to null when mastodon spoiler_text is empty', function () {
    $status = [
        'id' => '1',
        'content' => '<p>hello</p>',
        'created_at' => '2024-01-01T00:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'spoiler_text' => '',
        'sensitive' => false,
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => 'https://mastodon.example/av.jpg'],
        'media_attachments' => [],
        'emojis' => [],
        'card' => null,
        'quote' => null,
        'quote_id' => null,
        'tags' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['cw_category'])->toBeNull()
        ->and($post['cw_categories'])->toBe([]);
});

it('extracts cw_text from a bluesky reply_to parent with its own labels', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:user/app.bsky.feed.post/1',
            'author' => ['handle' => 'user.bsky.social', 'displayName' => 'User'],
            'record' => ['text' => 'reply', 'createdAt' => '2024-01-15T11:00:00.000Z'],
        ],
        'reply' => [
            'parent' => [
                'uri' => 'at://did:plc:alice/app.bsky.feed.post/0',
                'author' => ['did' => 'did:plc:alice', 'handle' => 'alice.bsky.social', 'displayName' => 'Alice'],
                'record' => ['text' => 'nsfw parent post', 'createdAt' => '2024-01-15T10:00:00.000Z'],
                'labels' => [['val' => 'porn', 'src' => 'did:plc:alice']],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['reply_to']['cw_text'])->toBe('Adult content')
        ->and($post['reply_to']['cw_category'])->toBe('adult')
        ->and($post['reply_to']['cw_label_source'])->toBe('self')
        ->and($post['reply_to']['sensitive_media'])->toBeTrue();
});

it('leaves cw_text null on a bluesky reply_to parent with no labels', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:user/app.bsky.feed.post/1',
            'author' => ['handle' => 'user.bsky.social', 'displayName' => 'User'],
            'record' => ['text' => 'reply', 'createdAt' => '2024-01-15T11:00:00.000Z'],
        ],
        'reply' => [
            'parent' => [
                'uri' => 'at://did:plc:alice/app.bsky.feed.post/0',
                'author' => ['did' => 'did:plc:alice', 'handle' => 'alice.bsky.social', 'displayName' => 'Alice'],
                'record' => ['text' => 'ordinary parent post', 'createdAt' => '2024-01-15T10:00:00.000Z'],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['reply_to']['cw_text'])->toBeNull()
        ->and($post['reply_to']['cw_category'])->toBeNull();
});

it('extracts cw_text from a bluesky quoted_post record with its own labels', function () {
    $feedPost = [
        'post' => [
            'uri' => 'at://did:plc:user/app.bsky.feed.post/1',
            'author' => ['handle' => 'user.bsky.social', 'displayName' => 'User'],
            'record' => ['text' => 'check this out', 'createdAt' => '2024-01-15T11:00:00.000Z'],
            'embed' => [
                '$type' => 'app.bsky.embed.record#view',
                'record' => [
                    '$type' => 'app.bsky.embed.record#viewRecord',
                    'uri' => 'at://did:plc:bob/app.bsky.feed.post/0',
                    'author' => ['did' => 'did:plc:bob', 'handle' => 'bob.bsky.social', 'displayName' => 'Bob'],
                    'value' => ['text' => 'graphic quoted post', 'createdAt' => '2024-01-15T10:00:00.000Z'],
                    'labels' => [['val' => 'gore', 'src' => 'did:plc:bob']],
                ],
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromBluesky($feedPost);

    expect($post['quoted_post']['cw_text'])->toBe('Graphic media')
        ->and($post['quoted_post']['cw_category'])->toBe('graphic')
        ->and($post['quoted_post']['cw_label_source'])->toBe('self');
});

it('extracts cw_text from a mastodon reply_to parent with its own spoiler_text', function () {
    $parentStatus = [
        'account' => ['display_name' => 'Alice', 'acct' => 'alice', 'avatar' => ''],
        'url' => 'https://mastodon.example/@alice/0',
        'content' => '<p>original</p>',
        'created_at' => '2024-01-15T09:00:00.000Z',
        'spoiler_text' => 'CW: spoilers',
        'sensitive' => true,
    ];
    $status = [
        'id' => '1',
        'content' => '<p>reply</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'in_reply_to_id' => '0',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'mentions' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', $parentStatus);

    expect($post['reply_to']['cw_text'])->toBe('CW: spoilers')
        ->and($post['reply_to']['cw_category'])->toBe('generic')
        ->and($post['reply_to']['cw_label_source'])->toBe('self')
        ->and($post['reply_to']['sensitive_media'])->toBeTrue();
});

it('extracts cw_text from a mastodon quoted_post with its own spoiler_text', function () {
    $status = [
        'id' => '1',
        'content' => '<p>look at this</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'mentions' => [],
        'quote' => [
            'quoted_status' => [
                'account' => ['display_name' => 'Bob', 'acct' => 'bob', 'avatar' => ''],
                'url' => 'https://mastodon.example/@bob/2',
                'content' => '<p>quoted content</p>',
                'created_at' => '2024-01-15T09:00:00.000Z',
                'spoiler_text' => 'CW: quoted spoiler',
                'sensitive' => false,
            ],
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example');

    expect($post['quoted_post']['cw_text'])->toBe('CW: quoted spoiler')
        ->and($post['quoted_post']['cw_category'])->toBe('generic')
        ->and($post['quoted_post']['cw_label_source'])->toBe('self');
});

it('exposes the link card of a link-only mastodon parent in reply_to', function () {
    $parent = [
        'url' => 'https://mastodon.social/@original/456',
        'content' => '<p><a href="https://example.com/article" rel="nofollow">example.com/article</a></p>',
        'account' => ['display_name' => 'Original User', 'acct' => 'original', 'avatar' => ''],
        'card' => [
            'url' => 'https://example.com/article',
            'title' => 'An Article',
            'image' => 'https://example.com/a.jpg',
        ],
    ];

    $status = [
        'id' => '789',
        'content' => '<p>believe it when I see it</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/789',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', $parent);

    expect($post['reply_to']['body'])->toBe('')
        ->and($post['reply_to']['link_url'])->toBe('https://example.com/article')
        ->and($post['reply_to']['link_title'])->toBe('An Article')
        ->and($post['reply_to']['link_image'])->toBe('https://example.com/a.jpg');
});

it('exposes the link card of a link-only mastodon quoted post', function () {
    $status = [
        'id' => '1',
        'content' => '<p>my comment</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
        'quote_id' => '99',
    ];

    $quoteStatus = [
        'id' => '99',
        'content' => '<p><a href="https://example.com/story">example.com/story</a></p>',
        'created_at' => '2024-01-14T09:00:00.000Z',
        'url' => 'https://mastodon.social/@author/99',
        'account' => ['display_name' => 'Quoted Author', 'acct' => 'author', 'avatar' => ''],
        'card' => [
            'url' => 'https://example.com/story',
            'title' => 'A Story',
            'image' => 'https://example.com/s.jpg',
        ],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', quoteStatus: $quoteStatus);

    expect($post['quoted_post']['link_url'])->toBe('https://example.com/story')
        ->and($post['quoted_post']['link_title'])->toBe('A Story')
        ->and($post['quoted_post']['link_image'])->toBe('https://example.com/s.jpg');
});

it('falls back to the first non-mention html link for a nested post without a card', function () {
    $parent = [
        'url' => 'https://mastodon.social/@original/456',
        'content' => '<p><a href="https://mastodon.social/@someone" class="u-url mention">@someone</a> '
            .'<a href="https://example.com/page" rel="nofollow">example.com/page</a></p>',
        'account' => ['display_name' => 'Original User', 'acct' => 'original', 'avatar' => ''],
        'card' => null,
    ];

    $status = [
        'id' => '789',
        'content' => '<p>reply</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/789',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    $post = (new PostNormalizer)->fromMastodon($status, 'mastodon.example', $parent);

    expect($post['reply_to']['link_url'])->toBe('https://example.com/page')
        ->and($post['reply_to']['link_title'])->toBeNull()
        ->and($post['reply_to']['link_image'])->toBeNull();
});

it('cleans up html that was escaped into a mastodon post as text', function (string $content, string $expected) {
    $status = [
        'id' => '1',
        'content' => $content,
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    expect((new PostNormalizer)->fromMastodon($status, 'mastodon.example')['body'])->toBe($expected);
})->with([
    'escaped paragraph with double-escaped entities' => [
        '<p>Headlines &lt;p&gt;The t&amp;auml;gliche &amp;bdquo;News&amp;ldquo;&lt;/p&gt;</p>',
        'Headlines The tägliche „News“',
    ],
    'escaped formatting inside a paragraph' => [
        '<p>&lt;p class="x"&gt;One &lt;strong&gt;two&lt;/strong&gt;&lt;br /&gt;three&lt;/p&gt;</p>',
        "One two\nthree",
    ],
    'someone writing about a tag' => ['<p>Never use &lt;br&gt; inside a &lt;div&gt;</p>', 'Never use <br> inside a <div>'],
    'a heart' => ['<p>I &lt;3 this</p>', 'I <3 this'],
]);

it('keeps line breaks written as self-closing br tags', function () {
    $status = [
        'id' => '1',
        'content' => '<p>Calvi, Corsica<br />More here</p>',
        'created_at' => '2024-01-15T10:00:00.000Z',
        'url' => 'https://mastodon.example/@user/1',
        'account' => ['display_name' => 'User', 'acct' => 'user', 'avatar' => ''],
        'media_attachments' => [],
    ];

    expect((new PostNormalizer)->fromMastodon($status, 'mastodon.example')['body'])->toBe("Calvi, Corsica\nMore here");
});
