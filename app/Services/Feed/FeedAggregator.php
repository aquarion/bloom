<?php

namespace App\Services\Feed;

use App\Enums\ProviderType;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Bluesky\BlueskyFeedService;
use App\Services\Mastodon\MastodonFeedService;
use App\Socialite\Bluesky\SessionRevokedException;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class FeedAggregator
{
    // Bounds a self-reply thread walk (#53) — prevents a pathological long tweetstorm
    // from ballooning a single feed item's fetch cost or on-screen playtime.
    private const MAX_THREAD_DEPTH = 10;

    // Caps how many blocking getContext()/getPostThread() lookups a single account's
    // batch will attempt per fetch() call (#53). These run synchronously, one per
    // candidate post, on the request thread that renders first load — uncapped, a
    // timeline with many reply-having posts (especially cold-cache, across several
    // accounts) can chain enough sequential network round-trips to blow past Octane's
    // per-request max_execution_time (config/octane.php). Newest posts are checked
    // first, so the cap only ever costs thread-grouping on older items.
    private const MAX_THREAD_LOOKUPS_PER_BATCH = 5;

    // How long one Bluesky account can spend loading before its posts are shown without any
    // more thread or mention lookups. People choose their own server, and some are slow. Leaves
    // room under Octane's max_execution_time for a lookup that has already started.
    private const EXTRAS_DEADLINE_SECONDS = 12;

    public function __construct(
        private MastodonFeedService $mastodon,
        private BlueskyFeedService $bluesky,
        private PostNormalizer $normalizer,
    ) {}

    public function fetch(User $user, int $limit = 20, ?string $cursor = null, bool $mentionsEnabled = false): array
    {
        $user->loadMissing('socialAccounts');

        $cursors = [];
        if ($cursor) {
            $decoded = base64_decode($cursor, true);
            if ($decoded !== false) {
                $parsed = json_decode($decoded, true);
                if (is_array($parsed)) {
                    $cursors = $parsed;
                }
            }
        }
        $posts = collect();

        foreach ($user->socialAccounts as $account) {
            $result = $this->fetchAccount($user, $account, $cursors[$account->id] ?? null, $mentionsEnabled);
            $posts = $posts->concat($result['posts']);
            if ($result['next_cursor']) {
                $cursors[$account->id] = $result['next_cursor'];
            }
        }

        $deduped = $this->dedupe($posts);

        $muteWords = $user->getPreference('mute_words', []);
        $deduped = $this->applyMuteWords($deduped, $muteWords);

        $cwLabelWhitelist = $user->getPreference('cw_label_whitelist', []);
        $deduped = $this->applyCwWhitelist($deduped, $cwLabelWhitelist);

        $nextCursor = ! empty($deduped) ? base64_encode(json_encode($cursors)) : null;

        return ['posts' => $deduped, 'next_cursor' => $nextCursor];
    }

    /**
     * Fetch and normalise posts for a single social account — timeline, parent/quote
     * lookups, self-reply thread grouping, mention resolution, and age cutoff.
     *
     * Deliberately does not do cross-account work (dedup, mute words, CW whitelist):
     * fetch() layers that on top after combining several accounts' results, and
     * FeedAccountController applies applyMuteWords()/applyCwWhitelist() itself for
     * the single-account JSON endpoint, since a lone account has nothing to dedupe
     * against.
     *
     * 'failed' is true when the fetch hit a temporary provider error, or an unexpected one
     * such as a malformed payload. It tells those apart from an account that genuinely has no
     * more posts. An unexpected error may well repeat, but the feed gives up after a few tries
     * and says the account failed, where an empty page would drop it silently.
     *
     * @return array{posts: array<int, array<string, mixed>>, next_cursor: ?string, failed?: bool}
     */
    public function fetchAccount(User $user, SocialAccount $account, ?string $cursor = null, bool $mentionsEnabled = false): array
    {
        $defaultLimit = config('feed.per_provider_limit', 20);
        $normalised = [];
        $nextCursor = null;
        $authAccount = null;
        // Pre-normalisation items for this account's batch, kept alongside $normalised
        // (same order/count) so self-reply thread detection can inspect provider-specific
        // fields (reply counts, raw ids) that don't survive normalisation. $threadAccount is
        // whichever account authenticates context/thread lookups for this batch (mirrors the
        // account already used for that branch's own timeline fetch — null skips thread
        // detection entirely, e.g. an unauthenticated public Mastodon instance).
        $rawItems = [];
        $threadAccount = null;
        $threadSourceHandle = null;
        $extrasDeadline = now()->addSeconds(self::EXTRAS_DEADLINE_SECONDS);

        try {
            if ($account->feed_type === 'home' && $account->provider === ProviderType::Mastodon) {
                $host = parse_url($account->instance_url, PHP_URL_HOST);
                $perAccountLimit = $account->getPreference('max_posts', $defaultLimit);
                $statuses = $this->mastodon->getHomeTimeline($account, $perAccountLimit, $cursor);

                $parents = $this->fetchMastodonStatuses($account, $statuses, fn ($s) => ($s['reblog'] ?? $s)['in_reply_to_id'] ?? null);
                // Quote IDs point to foreign posts — they are never in the timeline batch,
                // so the batch short-circuit inside fetchMastodonStatuses is always bypassed here.
                $quotes = $this->fetchMastodonStatuses($account, $statuses, fn ($s) => ($s['reblog'] ?? $s)['quote_id'] ?? null);

                $normalised = array_map(function ($s) use ($host, $parents, $quotes, $account, $mentionsEnabled) {
                    $source = $s['reblog'] ?? $s;
                    // $quoteId matches the key used by the extractor above, so $quotes[$quoteId] resolves
                    // the pre-fetched status (or null if unavailable) to pass into the normalizer.
                    $quoteId = $source['quote_id'] ?? null;

                    return $this->normalizer->fromMastodon(
                        $s,
                        $host,
                        $parents[$source['in_reply_to_id'] ?? ''] ?? null,
                        $account->handle,
                        $quoteId ? ($quotes[$quoteId] ?? null) : null,
                        $mentionsEnabled,
                    );
                }, $statuses);
                $rawItems = $statuses;
                $threadAccount = $account;
                $threadSourceHandle = $account->handle;

                if ($mentionsEnabled) {
                    $normalised = $this->mastodon->resolveMentionProfiles($normalised, $account);
                }

                $nextCursor = ! empty($statuses) ? end($statuses)['id'] : null;
            } elseif ($account->feed_type === 'public_mastodon') {
                $host = parse_url($account->instance_url, PHP_URL_HOST);
                $perAccountLimit = $account->getPreference('max_posts', $defaultLimit);
                $statuses = $this->mastodon->getPublicTimeline($account->instance_url, $perAccountLimit);

                if ($statuses === null) {
                    // Instance requires auth — fall back to a home account on the same instance
                    $authAccount = $user->socialAccounts
                        ->where('provider', 'mastodon')
                        ->where('feed_type', 'home')
                        ->first(fn ($a) => parse_url($a->instance_url, PHP_URL_HOST) === $host);

                    if ($authAccount === null) {
                        Log::warning('Public Mastodon instance requires auth with no matching home account', [
                            'account_id' => $account->id,
                            'host' => $host,
                        ]);
                        $account->update(['auth_failed_at' => now()]);

                        return ['posts' => [], 'next_cursor' => null];
                    }

                    Log::info('Public Mastodon instance requires auth; falling back to home timeline', [
                        'account_id' => $account->id,
                        'host' => $host,
                        'auth_account_id' => $authAccount->id,
                    ]);

                    $statuses = $this->mastodon->getHomeTimeline($authAccount, $perAccountLimit, $cursor);

                    if ($account->auth_failed_at !== null) {
                        $account->update(['auth_failed_at' => null]);
                    }
                }

                $parents = $authAccount !== null
                    ? $this->fetchMastodonStatuses($authAccount, $statuses, fn ($s) => ($s['reblog'] ?? $s)['in_reply_to_id'] ?? null)
                    : [];
                $quotes = $authAccount !== null
                    ? $this->fetchMastodonStatuses($authAccount, $statuses, fn ($s) => ($s['reblog'] ?? $s)['quote_id'] ?? null)
                    : [];

                $normalised = array_map(function ($s) use ($host, $parents, $quotes, $mentionsEnabled) {
                    $source = $s['reblog'] ?? $s;
                    $quoteId = $source['quote_id'] ?? null;

                    return $this->normalizer->fromMastodon(
                        $s,
                        $host,
                        $parents[$source['in_reply_to_id'] ?? ''] ?? null,
                        null,
                        $quoteId ? ($quotes[$quoteId] ?? null) : null,
                        $mentionsEnabled,
                    );
                }, $statuses);
                $rawItems = $statuses;
                // No sourceHandle for this branch's own normalizer calls either (see above) —
                // a public timeline isn't scoped to a single authenticated account's handle.
                $threadAccount = $authAccount;

                if ($mentionsEnabled && $authAccount !== null) {
                    $normalised = $this->mastodon->resolveMentionProfiles($normalised, $authAccount);
                }

                $nextCursor = null;
            } elseif ($account->feed_type === 'home') {
                $perAccountLimit = $account->getPreference('max_posts', $defaultLimit);
                $result = $this->bluesky->getHomeTimeline($account, $perAccountLimit, $cursor);
                $normalised = array_map(fn ($p) => $this->normalizer->fromBluesky($p, $account->handle, $mentionsEnabled), $result['posts']);
                $rawItems = $result['posts'];
                $threadAccount = $account;
                $threadSourceHandle = $account->handle;

                if ($mentionsEnabled) {
                    $normalised = $this->bluesky->resolveMentionProfiles($normalised, $account, $extrasDeadline);
                }

                $nextCursor = $result['cursor'] ?: null;
            } elseif ($account->feed_type === 'bluesky_feed') {
                $feedUri = $account->getPreference('feed_uri');
                if (empty($feedUri)) {
                    Log::warning('bluesky_feed account is missing feed_uri', ['account_id' => $account->id]);

                    return ['posts' => [], 'next_cursor' => null];
                }

                $homeAccount = $account->feedReader($user->socialAccounts);

                if ($homeAccount === null) {
                    Log::warning('bluesky_feed account has no associated home account', ['account_id' => $account->id]);

                    return ['posts' => [], 'next_cursor' => null];
                }

                $perAccountLimit = $account->getPreference('max_posts', $defaultLimit);
                $result = $this->bluesky->getFeed($homeAccount, $feedUri, $perAccountLimit, $cursor);
                $normalised = array_map(fn ($p) => $this->normalizer->fromBluesky($p, $homeAccount->handle, $mentionsEnabled), $result['posts']);
                $rawItems = $result['posts'];
                $threadAccount = $homeAccount;
                $threadSourceHandle = $homeAccount->handle;

                if ($mentionsEnabled) {
                    $normalised = $this->bluesky->resolveMentionProfiles($normalised, $homeAccount, $extrasDeadline);
                }

                $nextCursor = $result['cursor'] ?: null;
            }
        } catch (SessionRevokedException) {
            // The account has already been marked as needing to reconnect, so retrying can't help.
            return ['posts' => [], 'next_cursor' => null, 'failed' => false];
        } catch (ConnectionException|RequestException $e) {
            Log::warning('Provider request failed for account', [
                'account_id' => $account->id,
                'auth_account_id' => $authAccount?->id,
                'provider' => $account->provider->value,
                'feed_type' => $account->feed_type,
                'http_status' => $e instanceof RequestException ? $e->response->status() : null,
                'error' => $e->getMessage(),
            ]);

            return ['posts' => [], 'next_cursor' => null, 'failed' => $this->isTemporaryFailure($e)];
        } catch (\Throwable $e) {
            Log::error('Unexpected error fetching feed for account', [
                'account_id' => $account->id,
                'auth_account_id' => $authAccount?->id,
                'provider' => $account->provider->value,
                'exception' => $e::class,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return ['posts' => [], 'next_cursor' => null, 'failed' => true];
        }

        $feedName = $account->feed_name;
        $normalised = array_map(function (array $post) use ($account, $feedName) {
            $post['feed_type'] = $account->feed_type;
            $post['feed_name'] = $feedName;

            return $post;
        }, $normalised);

        if ($threadAccount !== null) {
            // parse_url() can return null/false for a malformed or scheme-less
            // instance_url — attachMastodonThreads() requires a string host, so
            // check upfront rather than relying on the catch below for what's
            // an expected, mundane edge case rather than a genuine bug.
            $threadHost = $account->provider === ProviderType::Mastodon
                ? parse_url($threadAccount->instance_url, PHP_URL_HOST)
                : null;

            if ($account->provider === ProviderType::Mastodon && ! is_string($threadHost)) {
                Log::warning('Skipping thread detection: could not parse host from instance_url', [
                    'account_id' => $account->id,
                    'thread_account_id' => $threadAccount->id,
                    'instance_url' => $threadAccount->instance_url,
                ]);
            } else {
                try {
                    $normalised = $account->provider === ProviderType::Mastodon
                        ? $this->attachMastodonThreads($normalised, $rawItems, $threadAccount, $threadHost, $threadSourceHandle, $mentionsEnabled)
                        : $this->attachBlueskyThreads($normalised, $rawItems, $threadAccount, $threadSourceHandle, $mentionsEnabled, $extrasDeadline);
                } catch (\Throwable $e) {
                    // Thread detection is an enhancement, not core to rendering the feed —
                    // a malformed API response or chain-walking bug here shouldn't take down
                    // the whole page. Fall back to $normalised as already built (ungrouped).
                    Log::error('Thread detection failed for account; falling back to ungrouped posts', [
                        'account_id' => $account->id,
                        'thread_account_id' => $threadAccount->id,
                        'provider' => $account->provider->value,
                        'exception' => $e::class,
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString(),
                    ]);
                }
            }
        }

        if ($account->provider === ProviderType::Bluesky && $account->feed_type === 'home') {
            $normalised = $this->markBlueskyHosting($normalised, $account->isHostedByBluesky());
        }

        $recent = $this->applyAgeCutoff($normalised, $this->resolveMaxAgeDays($user, $account));

        // Home timelines run newest to oldest, so once a whole page is too old, so is
        // everything after it. Without this, the feed would work back through the
        // account's whole history, finding nothing it can show, before it could loop.
        if ($account->feed_type === 'home' && $normalised !== [] && $recent === []) {
            $nextCursor = null;
        }

        return ['posts' => $recent, 'next_cursor' => $nextCursor];
    }

    /**
     * Thread entries are marked too, because Keep up can play them by themselves.
     *
     * @param  array<int, array<string, mixed>>  $posts
     * @return array<int, array<string, mixed>>
     */
    private function markBlueskyHosting(array $posts, bool $hostedByBluesky): array
    {
        return array_map(function (array $post) use ($hostedByBluesky): array {
            $post['hosted_by_bluesky'] = $hostedByBluesky;

            if (isset($post['thread'])) {
                $post['thread'] = $this->markBlueskyHosting($post['thread'], $hostedByBluesky);
            }

            return $post;
        }, $posts);
    }

    /**
     * Timeouts, rate limits and provider-side errors can clear up by themselves. Any other
     * 4xx (a revoked token, say) needs the user to act, so retrying it would be pointless.
     */
    private function isTemporaryFailure(ConnectionException|RequestException $e): bool
    {
        if ($e instanceof ConnectionException) {
            return true;
        }

        $status = $e->response->status();

        return $status >= 500 || in_array($status, [408, 429], true);
    }

    /**
     * Cross-account de-duplication: exact match on original_url (or id, for posts
     * without one — keeps the newest of a repeated boost) plus a fuzzy content-similarity
     * pass that catches the same story/boost reposted from two different connected accounts
     * within a day of each other. Scoped to a single fetch()/fetchAccount() call's own
     * batch — not persisted across pagination.
     *
     * @param  Collection<int, array<string, mixed>>  $posts
     * @return array<int, array<string, mixed>>
     */
    public function dedupe(Collection $posts): array
    {
        // Memory ceiling — prevent unbounded allocations when many accounts
        // are connected or per-feed limits are high. Not a diversity floor:
        // the dedup pool should include everything fetched.
        $bufferSize = config('feed.buffer_size', 200);
        $sorted = $posts->sortByDesc('created_at')->values();

        $seen = [];
        $seenBodies = [];

        return $sorted->filter(function ($post) use (&$seen, &$seenBodies) {
            $key = $post['original_url'] ?: $post['id'];
            if (isset($seen[$key])) {
                return false;
            }
            $seen[$key] = true;

            // Content similarity dedup
            $normBody = $this->normaliseBodyForDedup((string) ($post['body'] ?? ''));
            if (mb_strlen($normBody, 'UTF-8') >= 30) {
                $postTime = strtotime($post['created_at'] ?? '');
                if ($postTime === false) {
                    Log::warning('FeedAggregator: unparseable created_at in dedup', ['post_id' => $post['id'] ?? 'unknown']);
                    $seenBodies[] = [$normBody, 0];

                    return true;
                }
                foreach ($seenBodies as [$existingBody, $existingTime]) {
                    if (abs($postTime - $existingTime) <= 86400) {
                        similar_text($normBody, $existingBody, $pct);
                        if ($pct >= 80.0) {
                            return false;
                        }
                    }
                }
                $seenBodies[] = [$normBody, $postTime];
            }

            return true;
        })->values()->take($bufferSize)->all();
    }

    private function resolveMaxAgeDays(User $user, SocialAccount $account): ?int
    {
        // Account level: null means "inherit from user" (per SocialAccount defaults design).
        // A non-null value overrides; 0 is treated as "no cutoff".
        $accountStored = is_array($account->feed_settings) ? $account->feed_settings : [];
        if (array_key_exists('max_age_days', $accountStored)) {
            $accountLevel = $accountStored['max_age_days'];

            return ($accountLevel === null || $accountLevel === 0) ? null : (int) $accountLevel;
        }

        // User level: check raw stored prefs so explicit null or 0 disables the cutoff.
        $userStored = is_array($user->feed_preferences) ? $user->feed_preferences : [];
        if (array_key_exists('max_age_days', $userStored)) {
            $userLevel = $userStored['max_age_days'];

            return ($userLevel === null || $userLevel === 0) ? null : (int) $userLevel;
        }

        // User model default (7) is the authoritative fallback.
        return (int) $user->getPreference('max_age_days', 7);
    }

    private function applyAgeCutoff(array $posts, ?int $maxAgeDays): array
    {
        if ($maxAgeDays === null) {
            return $posts;
        }

        $cutoff = now()->subDays($maxAgeDays);

        return array_values(array_filter($posts, function (array $post) use ($cutoff) {
            $isBoosted = ($post['boosted_by'] ?? null) !== null;
            $dateToCheck = $isBoosted
                ? ($post['boosted_by_created_at'] ?? $post['created_at'] ?? null)
                : ($post['created_at'] ?? null);

            if ($dateToCheck === null) {
                return false;
            }

            return Carbon::parse($dateToCheck)->gte($cutoff);
        }));
    }

    private function normaliseBodyForDedup(string $body): string
    {
        $text = mb_strtolower($body, 'UTF-8');
        $text = preg_replace('/https?:\/\/\S+/u', '', $text) ?? $text;
        $text = preg_replace('/#[\p{L}\p{N}_]+/u', '', $text) ?? $text;
        $text = preg_replace('/[^\p{L}\p{N}\s]/u', '', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    public function applyMuteWords(array $posts, array $muteWords): array
    {
        if (empty($muteWords)) {
            return $posts;
        }

        $kept = array_values(array_filter(
            $posts,
            fn (array $post) => ! $this->containsMuteWord($post, $muteWords),
        ));

        // A muted thread entry still plays within its thread, but mustn't be shown by itself.
        return array_map(function (array $post) use ($muteWords) {
            foreach ($post['thread'] ?? [] as $i => $entry) {
                if (($entry['in_timeline'] ?? false) && $this->containsMuteWord($entry, $muteWords)) {
                    $post['thread'][$i]['in_timeline'] = false;
                }
            }

            return $post;
        }, $kept);
    }

    private function containsMuteWord(array $post, array $muteWords): bool
    {
        $body = mb_strtolower($post['body'], 'UTF-8');

        foreach ($muteWords as $word) {
            if (mb_strpos($body, mb_strtolower($word, 'UTF-8')) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Unlike applyMuteWords(), a whitelisted CW category doesn't remove the post —
     * it just suppresses the CW fields so PostContent no longer shows an overlay for it,
     * on both the post itself and any nested reply/quoted post carrying the same category.
     */
    public function applyCwWhitelist(array $posts, array $whitelist): array
    {
        if (empty($whitelist)) {
            return $posts;
        }

        return array_map(fn (array $post) => $this->suppressWhitelistedCw($post, $whitelist), $posts);
    }

    private function suppressWhitelistedCw(array $post, array $whitelist): array
    {
        $post = $this->clearCwFieldsIfWhitelisted($post, $whitelist);

        foreach (['reply_to', 'quoted_post'] as $nestedKey) {
            if (is_array($post[$nestedKey] ?? null)) {
                $post[$nestedKey] = $this->clearCwFieldsIfWhitelisted($post[$nestedKey], $whitelist);
            }
        }

        return $post;
    }

    /**
     * A post can carry labels from more than one CW category at once (e.g. Bluesky 'porn' +
     * 'self-harm' collapses to a single display cw_category but touches both 'adult' and
     * 'safety'). Only clear the CW when every category it touches is whitelisted — checking
     * just the single display cw_category would let whitelisting 'adult' alone silently also
     * suppress an unrelated, non-whitelisted 'safety' warning.
     *
     * @param  array<int, string>  $whitelist
     */
    private function clearCwFieldsIfWhitelisted(array $node, array $whitelist): array
    {
        $categories = $node['cw_categories'] ?? [];

        if (empty($categories) || array_diff($categories, $whitelist)) {
            return $node;
        }

        return array_merge($node, [
            'cw_text' => null,
            'cw_is_author_level' => false,
            'cw_label_source' => null,
            'cw_category' => null,
            'cw_categories' => [],
        ]);
    }

    private function fetchMastodonStatuses(SocialAccount $account, array $statuses, callable $idExtractor): array
    {
        $batchById = array_column($statuses, null, 'id');
        $ids = array_filter(array_unique(array_map($idExtractor, $statuses)));

        $result = [];
        foreach ($ids as $id) {
            if (isset($batchById[$id])) {
                $result[$id] = $batchById[$id];
            } else {
                $fetched = $this->mastodon->getStatus($account, $id);
                if ($fetched !== null) {
                    $result[$id] = $fetched;
                }
            }
        }

        return $result;
    }

    /**
     * Detects self-reply chains (tweetstorms, #53) and flowing back-and-forth conversations
     * (#313) among $normalised, and attaches the continuation posts as a 'thread' key on the
     * head post, so the frontend can play them as one sequential group. Only walks a single
     * unambiguous path — branching replies, or a third distinct person joining the exchange,
     * stop the chain rather than guessing which path to follow. Continuation posts are
     * re-normalised the same way a top-level post would be, keeping a "replying to" panel only
     * where it's a genuine cross-author reply (a flowing #313 conversation needs it to stay
     * legible) and suppressing it for a same-author continuation (redundant "replying to self"
     * in a tweetstorm) — and removed from $normalised so they don't also surface as their own
     * standalone feed item.
     *
     * @param  array<int, array<string, mixed>>  $normalised
     * @param  array<int, array<string, mixed>>  $statuses  Same order/count as $normalised.
     */
    private function attachMastodonThreads(array $normalised, array $statuses, SocialAccount $contextAccount, string $host, ?string $sourceHandle, bool $mentionsEnabled): array
    {
        $consumedUrls = [];
        $lookupsRemaining = self::MAX_THREAD_LOOKUPS_PER_BATCH;

        foreach ($normalised as $i => &$post) {
            $raw = $statuses[$i]['reblog'] ?? $statuses[$i] ?? null;
            $authorAcct = $raw['account']['acct'] ?? null;

            if ($raw === null || $authorAcct === null || ($raw['replies_count'] ?? 0) < 1) {
                continue;
            }

            if ($lookupsRemaining <= 0) {
                continue;
            }
            $lookupsRemaining--;

            $context = $this->mastodon->getContext($contextAccount, $raw['id']);
            if ($context === null || empty($context['descendants'])) {
                continue;
            }

            $byParent = [];
            foreach ($context['descendants'] as $descendant) {
                $byParent[$descendant['in_reply_to_id'] ?? '('][] = $descendant;
            }

            $chain = [];
            $currentId = $raw['id'];
            $participants = [$authorAcct => true];

            while (count($chain) < self::MAX_THREAD_DEPTH) {
                $repliesAtParent = $byParent[$currentId] ?? [];
                $replyAcct = $repliesAtParent[0]['account']['acct'] ?? null;

                // Require the parent to have exactly one reply, from one of at most two
                // participants — a third distinct person joining (or a branching reply)
                // makes the path ambiguous, so stop rather than guess which branch to follow.
                if (count($repliesAtParent) !== 1 || $replyAcct === null || ! $this->admitThreadParticipant($participants, $replyAcct)) {
                    break;
                }

                $chain[] = $repliesAtParent[0];
                $currentId = $repliesAtParent[0]['id'];
            }

            if (empty($chain)) {
                continue;
            }

            $chainStatuses = [$raw, ...$chain];
            $post['thread'] = [];

            foreach ($chainStatuses as $idx => $status) {
                $parentStatus = null;

                if ($idx > 0) {
                    $prevStatus = $chainStatuses[$idx - 1];
                    $childAcct = $status['account']['acct'] ?? null;
                    $prevAcct = $prevStatus['account']['acct'] ?? null;

                    if ($childAcct !== null && $prevAcct !== null && $childAcct !== $prevAcct) {
                        $parentStatus = $prevStatus;
                    }
                }

                $post['thread'][] = $this->normalizer->fromMastodon($status, $host, $parentStatus, $sourceHandle, null, $mentionsEnabled);
            }

            // The head keeps whatever it was genuinely replying to before this batch (e.g. the
            // thread starts mid-conversation), already computed by the outer normalisation pass.
            $post['thread'][0]['reply_to'] = $post['reply_to'];

            // Thread entries are re-normalised from raw data above, bypassing the
            // batch-level resolveMentionProfiles() call already made for $normalised —
            // resolve them here too so thread posts don't render unresolved mention chips.
            if ($mentionsEnabled) {
                $post['thread'] = $this->mastodon->resolveMentionProfiles($post['thread'], $contextAccount);
            }

            foreach (array_slice($post['thread'], 1) as $threadPost) {
                if ($threadPost['original_url'] !== '') {
                    $consumedUrls[$threadPost['original_url']] = true;
                }
            }
        }
        unset($post);

        return $this->foldIntoThreads($normalised, $consumedUrls);
    }

    /**
     * Bluesky counterpart to attachMastodonThreads() — same self-reply/flowing-conversation
     * chain detection and dedup, walking app.bsky.feed.getPostThread's nested 'replies' view
     * instead of Mastodon's flat ancestors/descendants list.
     *
     * @param  array<int, array<string, mixed>>  $normalised
     * @param  array<int, array<string, mixed>>  $feedPosts  Same order/count as $normalised (each a raw {post, reply?, reason?} entry).
     */
    private function attachBlueskyThreads(array $normalised, array $feedPosts, SocialAccount $contextAccount, ?string $sourceHandle, bool $mentionsEnabled, CarbonInterface $deadline): array
    {
        $consumedUrls = [];
        $lookupsRemaining = self::MAX_THREAD_LOOKUPS_PER_BATCH;

        foreach ($normalised as $i => &$post) {
            $raw = $feedPosts[$i]['post'] ?? null;
            $authorDid = $raw['author']['did'] ?? null;

            if ($raw === null || $authorDid === null || ($raw['replyCount'] ?? 0) < 1) {
                continue;
            }

            if ($lookupsRemaining <= 0 || $deadline->isPast()) {
                continue;
            }
            $lookupsRemaining--;

            $node = $this->bluesky->getPostThread($contextAccount, $raw['uri']);
            if ($node === null) {
                continue;
            }

            $chain = [];
            $participants = [$authorDid => true];

            while (count($chain) < self::MAX_THREAD_DEPTH) {
                $repliesAtNode = $node['replies'] ?? [];
                $replyDid = $repliesAtNode[0]['post']['author']['did'] ?? null;

                // Require exactly one reply, from one of at most two participants — a
                // third distinct person joining (or a branching reply) makes the path
                // ambiguous, so stop rather than guess which branch to follow.
                if (count($repliesAtNode) !== 1
                    || ($repliesAtNode[0]['$type'] ?? '') !== 'app.bsky.feed.defs#threadViewPost'
                    || $replyDid === null
                    || ! $this->admitThreadParticipant($participants, $replyDid)) {
                    break;
                }

                $node = $repliesAtNode[0];
                $chain[] = $node['post'];
            }

            if (empty($chain)) {
                continue;
            }

            $chainPosts = [$raw, ...$chain];
            $post['thread'] = [];

            foreach ($chainPosts as $idx => $chainPost) {
                $feedPost = ['post' => $chainPost];

                if ($idx > 0) {
                    $prevPost = $chainPosts[$idx - 1];
                    $childDid = $chainPost['author']['did'] ?? null;
                    $prevDid = $prevPost['author']['did'] ?? null;

                    if ($childDid !== null && $prevDid !== null && $childDid !== $prevDid) {
                        $feedPost['reply'] = ['parent' => $prevPost];
                    }
                }

                $post['thread'][] = $this->normalizer->fromBluesky($feedPost, $sourceHandle, $mentionsEnabled);
            }

            // The head keeps whatever it was genuinely replying to before this batch (e.g. the
            // thread starts mid-conversation), already computed by the outer normalisation pass.
            $post['thread'][0]['reply_to'] = $post['reply_to'];

            // Thread entries are re-normalised from raw data above, bypassing the
            // batch-level resolveMentionProfiles() call already made for $normalised —
            // resolve them here too so thread posts don't render unresolved mention chips.
            if ($mentionsEnabled) {
                $post['thread'] = $this->bluesky->resolveMentionProfiles($post['thread'], $contextAccount);
            }

            foreach (array_slice($post['thread'], 1) as $threadPost) {
                if ($threadPost['original_url'] !== '') {
                    $consumedUrls[$threadPost['original_url']] = true;
                }
            }
        }
        unset($post);

        return $this->foldIntoThreads($normalised, $consumedUrls);
    }

    /**
     * Removes posts that now play as part of a thread, and marks their thread entries with
     * 'in_timeline'. Sequential mode may have already played the head by the time a reply is
     * folded into it, and needs to know which entries it would otherwise have shown.
     *
     * @param  array<int, array<string, mixed>>  $posts
     * @param  array<string, true>  $consumedUrls
     * @return array<int, array<string, mixed>>
     */
    private function foldIntoThreads(array $posts, array $consumedUrls): array
    {
        if (empty($consumedUrls)) {
            return $posts;
        }

        $timelineUrls = array_flip(array_column($posts, 'original_url'));

        foreach ($posts as &$post) {
            foreach (array_slice($post['thread'] ?? [], 1, null, true) as $i => $entry) {
                if ($entry['original_url'] !== '' && isset($timelineUrls[$entry['original_url']])) {
                    $post['thread'][$i]['in_timeline'] = true;
                }
            }
        }
        unset($post);

        return array_values(array_filter(
            $posts,
            fn (array $post) => ! isset($consumedUrls[$post['original_url']]),
        ));
    }

    /**
     * Admits $author into a thread walk's participant set, capped at two distinct people —
     * a plain self-reply chain never grows past one, and a flowing back-and-forth (#313) is
     * allowed to alternate between exactly two, but a third distinct voice joining makes the
     * "single conversation" framing wrong, so the walk should stop rather than keep following it.
     *
     * @param  array<string, true>  $participants
     */
    private function admitThreadParticipant(array &$participants, string $author): bool
    {
        if (isset($participants[$author])) {
            return true;
        }

        if (count($participants) >= 2) {
            return false;
        }

        $participants[$author] = true;

        return true;
    }
}
