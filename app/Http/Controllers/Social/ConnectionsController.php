<?php

namespace App\Http\Controllers\Social;

use App\Enums\ProviderType;
use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\User;
use App\Rules\SafeInstanceUrl;
use App\Services\Bluesky\AccountSessionStore;
use App\Services\Bluesky\BlueskyFeedService;
use App\Services\Bluesky\BlueskyOAuth;
use App\Services\Bluesky\FeedLink;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ConnectionsController extends Controller
{
    public function __construct(private BlueskyFeedService $feeds, private BlueskyOAuth $oauth) {}

    public function edit(Request $request)
    {
        $homeAccounts = $this->blueskyHomeAccounts($request->user());

        $connections = $request->user()->socialAccounts()
            ->select('id', 'provider', 'feed_type', 'handle', 'instance_url', 'auth_failed_at', 'feed_settings', 'did')
            // Otherwise converting an account can move it, because the database sorts by server.
            ->orderBy('id')
            ->get()
            ->map(function (SocialAccount $account) use ($homeAccounts) {
                $attributes = [
                    ...$account->makeHidden('did')->toArray(),
                    'uses_oauth' => $account->usesBlueskyOAuth(),
                    'hosted_by_bluesky' => $account->isHostedByBluesky(),
                ];

                $reader = $account->feed_type === 'bluesky_feed' ? $account->feedReader($homeAccounts) : null;

                if ($reader === null) {
                    return $attributes;
                }

                // Resolved live (cache-backed, see BlueskyFeedService) rather than persisted
                // like feed_name — this is a cold, occasionally-visited page, so it's worth
                // self-healing if the feed's avatar or owner changes, unlike feed_name which
                // sits in the per-post hot path and can't afford a live call there.
                $feedUri = $account->getPreference('feed_uri');
                $generator = $feedUri ? $this->feeds->resolveFeedGenerator($reader, $feedUri) : null;

                $attributes['feed_avatar'] = $generator['avatar'] ?? null;
                $attributes['feed_creator_handle'] = $generator['creator_handle'] ?? null;

                return $attributes;
            });

        return Inertia::render('settings/connections', [
            'connections' => $connections,
            'blueskyOAuthAvailable' => $this->oauth->isConfigured(),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function storePublicMastodon(Request $request)
    {
        $request->validate([
            'instance_url' => ['required', 'url', 'starts_with:https://', new SafeInstanceUrl],
        ], attributes: ['instance_url' => 'instance URL']);

        $instanceUrl = rtrim($request->input('instance_url'), '/');

        $exists = SocialAccount::existsFor(
            $request->user(),
            ProviderType::Mastodon,
            instanceUrl: $instanceUrl,
            feedType: 'public_mastodon',
        );

        if ($exists) {
            return redirect()->route('connections.edit')
                ->with('status', 'public-mastodon-already-added');
        }

        $request->user()->socialAccounts()->create([
            'provider' => 'mastodon',
            'feed_type' => 'public_mastodon',
            'instance_url' => $instanceUrl,
        ]);

        return redirect()->route('connections.edit')
            ->with('status', 'public-mastodon-added');
    }

    public function storeBlueskyFeed(Request $request)
    {
        $request->validate([
            'feed_url' => 'required|string',
        ]);

        $homeAccounts = $this->blueskyHomeAccounts($request->user());

        if ($homeAccounts->isEmpty()) {
            throw ValidationException::withMessages([
                'feed_url' => 'You need a connected Bluesky account to subscribe to algorithmic feeds.',
            ]);
        }

        $feedUri = FeedLink::toAtUri($request->input('feed_url'));

        if ($feedUri === null) {
            throw ValidationException::withMessages([
                'feed_url' => "That isn't a link to a feed. It should look like https://bsky.app/profile/.../feed/..., from any Bluesky or atproto site, or be an at:// address.",
            ]);
        }

        if (SocialAccount::existsWithFeedUri($request->user(), $feedUri)) {
            return $this->feedAlreadyAdded();
        }

        $generator = null;

        // One server might not know a feed that another does, or might be down.
        foreach ($homeAccounts as $reader) {
            $generator = $this->feeds->resolveFeedGenerator($reader, $feedUri);

            if ($generator !== null) {
                break;
            }
        }

        if ($generator === null) {
            throw ValidationException::withMessages([
                'feed_url' => "Bloom couldn't find that feed. Check the link, or try again in a few minutes.",
            ]);
        }

        // The server's answer has the author's DID, which stays the same if their handle changes.
        $feedUri = FeedLink::toAtUri($generator['uri']) ?? $feedUri;
        // Feeds added before Bloom saved the DID can be under the handle.
        $handleUri = FeedLink::atUri((string) $generator['creator_handle'], basename($feedUri));

        if (SocialAccount::existsWithFeedUri($request->user(), $feedUri) || SocialAccount::existsWithFeedUri($request->user(), $handleUri)) {
            return $this->feedAlreadyAdded();
        }

        $request->user()->socialAccounts()->create([
            'provider' => 'bluesky',
            'feed_type' => 'bluesky_feed',
            'instance_url' => 'https://bsky.social',
            'feed_settings' => ['feed_uri' => $feedUri, 'feed_name' => $generator['display_name'], 'reader_id' => $reader->id],
        ]);

        return redirect()->route('connections.edit')
            ->with('status', 'bluesky-feed-added');
    }

    public function destroy(Request $request, SocialAccount $account)
    {
        Gate::authorize('delete', $account);

        $provider = $account->provider->value;

        if ($account->oauth_session !== null) {
            // Whatever goes wrong here, someone who wants to disconnect should be able to.
            rescue(fn () => $this->oauth->client(new AccountSessionStore($account))->revoke());
        }

        $account->delete();

        return redirect()->route('connections.edit')
            ->with('status', $provider.'-disconnected');
    }

    /** @return Collection<int, SocialAccount> Oldest first. */
    private function blueskyHomeAccounts(User $user): Collection
    {
        return $user->socialAccounts()
            ->where('provider', 'bluesky')
            ->where('feed_type', 'home')
            ->orderBy('id')
            ->get();
    }

    private function feedAlreadyAdded(): RedirectResponse
    {
        return redirect()->route('connections.edit')
            ->with('status', 'bluesky-feed-already-added');
    }
}
