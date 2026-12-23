<?php

namespace App\Http\Controllers;

use App\Services\Feed\PostNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class WelcomeController extends Controller
{
    // Suffixed with the instance, so that switching instance doesn't keep serving posts
    // cached from the old one.
    private const DATA_KEY = 'welcome.posts.data:';

    private const FRESH_KEY = 'welcome.posts.fresh:';

    private const DATA_TTL = 7 * 24 * 3600;

    private const FRESH_TTL = 6 * 3600;

    public function __construct(private PostNormalizer $normalizer) {}

    public function index()
    {
        if (auth()->check()) {
            return redirect()->route('feed');
        }

        return Inertia::render('welcome', [
            'initialPosts' => $this->getPosts(),
            'canRegister' => true,
        ]);
    }

    private function getPosts(): array
    {
        $instance = $this->instance();
        $dataKey = self::DATA_KEY.$instance;
        $freshKey = self::FRESH_KEY.$instance;

        $cached = Cache::get($dataKey);

        if ($cached !== null && Cache::has($freshKey)) {
            return $cached;
        }

        try {
            $posts = $this->fetchAndNormalize($instance);

            if (empty($posts)) {
                Log::warning('Welcome page post fetch returned no usable posts');
            } else {
                Cache::put($dataKey, $posts, now()->addSeconds(self::DATA_TTL));
                Cache::put($freshKey, true, now()->addSeconds(self::FRESH_TTL));

                return $posts;
            }
        } catch (\Throwable $e) {
            Log::warning('Welcome page post fetch failed', ['error' => $e->getMessage()]);
        }

        if ($cached !== null) {
            return $cached;
        }

        return $this->fallbackPosts();
    }

    private function instance(): string
    {
        return config('feed.welcome_instance', 'kind.social');
    }

    /**
     * Whether an author has opted in to being featured, and isn't automated. Mastodon's
     * `discoverable` flag is the closest thing to consent for appearing on a page like this.
     *
     * @param  array<string, mixed>  $status
     */
    private function canFeature(array $status): bool
    {
        $author = $status['account'] ?? [];

        return ($author['discoverable'] ?? false) === true && ! ($author['bot'] ?? false);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchAndNormalize(string $instance): array
    {
        $statuses = Http::timeout(10)
            ->get("https://{$instance}/api/v1/timelines/public", [
                'limit' => 40,
                ...(config('feed.welcome_local_only') ? ['local' => 'true'] : []),
            ])
            ->throw()
            ->json();

        $normalised = array_map(
            fn (array $status) => array_merge(
                $this->normalizer->fromMastodon($status, $instance, mentionsEnabled: false),
                [
                    'feed_type' => 'public_mastodon',
                    'feed_name' => $instance,
                    // Keep link cards to text only: a large preview image or video
                    // thumbnail doesn't fit beneath the sign-up buttons.
                    'link_image' => null,
                    'link_youtube_id' => null,
                ],
            ),
            array_filter($statuses, $this->canFeature(...)),
        );

        return array_values(array_filter(
            $normalised,
            fn (array $post) => $post['body'] !== '' && $post['cw_text'] === null && ! $post['sensitive_media']
        ));
    }

    private function fallbackPosts(): array
    {
        $now = now()->toIso8601String();

        // No feed_name: these are made up, so they mustn't be credited to a real instance.
        return [
            [
                'id' => 'welcome_1',
                'source' => 'mastodon',
                'source_handle' => '',
                'feed_type' => 'public_mastodon',
                'feed_name' => null,
                'author_name' => 'example_user',
                'author_handle' => '@example_user@example.social',
                'author_avatar' => '',
                'author_banner' => null,
                'body' => 'Just spotted a kingfisher by the canal. Those colours are absolutely unreal.',
                'media' => [],
                'created_at' => $now,
                'original_url' => '',
                'link_url' => null,
                'link_title' => null,
                'link_favicon' => null,
                'reply_to' => null,
                'quoted_post' => null,
                'boosted_by' => null,
                'boosted_by_avatar' => null,
                'boosted_by_handle' => null,
                'boosted_by_created_at' => null,
                'emojis' => [],
                'hashtags' => [],
            ],
            [
                'id' => 'welcome_2',
                'source' => 'mastodon',
                'source_handle' => '',
                'feed_type' => 'public_mastodon',
                'feed_name' => null,
                'author_name' => 'example_user2',
                'author_handle' => '@example_user2@example.social',
                'author_avatar' => '',
                'author_banner' => null,
                'body' => 'Shipped a feature I\'d been putting off for weeks. Turns out it only took two hours.',
                'media' => [],
                'created_at' => $now,
                'original_url' => '',
                'link_url' => null,
                'link_title' => null,
                'link_favicon' => null,
                'reply_to' => null,
                'quoted_post' => null,
                'boosted_by' => null,
                'boosted_by_avatar' => null,
                'boosted_by_handle' => null,
                'boosted_by_created_at' => null,
                'emojis' => [],
                'hashtags' => [],
            ],
            [
                'id' => 'welcome_3',
                'source' => 'bluesky',
                'source_handle' => '',
                'feed_type' => 'bluesky_feed',
                'feed_name' => null,
                'author_name' => 'example_user3',
                'author_handle' => '@example_user3.bsky.social',
                'author_avatar' => '',
                'author_banner' => null,
                'body' => 'The thing I like most about the open web is that nobody owns the conversation.',
                'media' => [],
                'created_at' => $now,
                'original_url' => '',
                'link_url' => null,
                'link_title' => null,
                'link_favicon' => null,
                'reply_to' => null,
                'quoted_post' => null,
                'boosted_by' => null,
                'boosted_by_avatar' => null,
                'boosted_by_handle' => null,
                'boosted_by_created_at' => null,
                'emojis' => [],
                'hashtags' => [],
            ],
        ];
    }
}
