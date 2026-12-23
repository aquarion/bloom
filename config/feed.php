<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Feed Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for feed aggregation and caching behavior.
    |
    */

    // Number of posts to fetch from each provider per request
    'per_provider_limit' => env('FEED_PER_PROVIDER_LIMIT', 20),

    // Maximum posts returned after aggregating and deduplicating all feeds.
    // Acts as a memory ceiling — set high enough that normal multi-account setups
    // are never cut. Only intended as a safety valve for unusual configurations.
    'buffer_size' => env('FEED_BUFFER_SIZE', 200),

    // Maximum characters shown in reply-to and quoted-post context panels
    'context_body_limit' => env('FEED_CONTEXT_BODY_LIMIT', 300),

    // Maximum characters shown in main post body
    'body_limit' => env('FEED_BODY_LIMIT', 512),

    // Maximum age of posts to show (days). Posts older than this are filtered unless boosted.
    // Set to null to disable. Overrideable per-user via feed_preferences.
    'max_age_days' => env('FEED_MAX_AGE_DAYS', 7),

    // Mastodon instance whose public timeline plays on the welcome page. It has to allow
    // signed-out timeline access. Ask its admins before pointing this at a new one.
    'welcome_instance' => env('FEED_WELCOME_INSTANCE', 'kind.social'),

    // Play only posts written on that instance, leaving out ones it received from others, so
    // that everything shown falls under its own moderation policy.
    'welcome_local_only' => env('FEED_WELCOME_LOCAL_ONLY', true),

    // When enabled, intercepts Mastodon/Bluesky API calls with fixture data (see
    // App\Services\Feed\FeedDemoFixtures) so the feed can be previewed locally without a
    // real connected account. Opt-in and local-dev only — never enable outside APP_ENV=local.
    'demo_mode' => env('FEED_DEMO_MODE', false),
];
