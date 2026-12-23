<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;
use App\Services\Bluesky\BlueskyOAuth;
use App\Services\Bluesky\TrialSessionStore;
use App\Socialite\Bluesky\AccountResolver;
use App\Socialite\Bluesky\BlueskyException;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Two\InvalidStateException;

/**
 * Trial only (#538): a bare page for trying Bluesky sign-in with real accounts.
 */
class BlueskyTrialController extends Controller
{
    /** Bluesky's own Discover feed. */
    private const DISCOVER_FEED = 'at://did:plc:z72i7hdynmk6r22z27h6tvur/app.bsky.feed.generator/whats-hot';

    /** Runs the blacksky-photos feed. */
    private const BLACKSKY_FEED_AUTHOR = 'rude1.blacksky.team';

    public function __construct(private BlueskyOAuth $oauth) {}

    public function index(Request $request): View
    {
        $accounts = array_filter(array_map(
            fn (string $did) => $this->store($request, $did)->load(),
            TrialSessionStore::didsFor($request->user()->id),
        ));

        return view('bluesky-trial', ['accounts' => $accounts, 'scope' => $this->oauth->config()->scope()]);
    }

    public function start(Request $request): RedirectResponse
    {
        $request->validate(['handle' => 'required|string|max:253']);

        return $this->report(fn () => $this->oauth->provider()->forAccount($request->input('handle'))->redirect());
    }

    public function callback(Request $request): RedirectResponse
    {
        return $this->report(function () use ($request): string {
            $session = $this->oauth->provider()->user()->session;
            $this->store($request, $session->did)->save($session);

            return "Connected {$session->handle}. Granted: {$session->scope}";
        });
    }

    /**
     * Make each kind of read Bloom relies on, to see whether the permissions cover them.
     */
    public function check(Request $request, string $did): RedirectResponse
    {
        return $this->report(function () use ($request, $did): string {
            $client = $this->oauth->client($this->store($request, $did));
            $lines = [];

            $read = function (string $method, array $query) use ($client, &$lines) {
                $response = $client->get($method, $query);
                $lines[] = "{$method}: {$response->status()} ".($response->successful() ? 'OK' : $response->body());

                return $response;
            };

            $post = $read('app.bsky.feed.getTimeline', ['limit' => 5])->json('feed.0.post.uri');
            $feed = $read('app.bsky.unspecced.getPopularFeedGenerators', ['limit' => 1])->json('feeds.0.uri');

            $read('app.bsky.actor.getProfiles', ['actors' => [$did]]);

            if ($post) {
                $read('app.bsky.feed.getPostThread', ['uri' => $post]);
            }

            $readFeed = function (string $name, string $uri) use ($read, &$lines): void {
                $lines[] = "\n{$name}";
                $read('app.bsky.feed.getFeedGenerator', ['feed' => $uri]);
                $posts = $read('app.bsky.feed.getFeed', ['feed' => $uri, 'limit' => 5])->json('feed');
                $lines[] = count($posts ?? []).' posts';
            };

            $feed
                ? $readFeed('First popular feed', $feed)
                : $readFeed('Discover (listed no popular feeds)', self::DISCOVER_FEED);

            try {
                $author = app(AccountResolver::class)->resolve(self::BLACKSKY_FEED_AUTHOR)->did;
                $readFeed('Blacksky photos', "at://{$author}/app.bsky.feed.generator/blacksky-photos");
            } catch (BlueskyException $exception) {
                $lines[] = "\nBlacksky photos\nCould not look up its author: {$exception->getMessage()}";
            }

            return implode("\n", $lines);
        });
    }

    public function refresh(Request $request, string $did): RedirectResponse
    {
        return $this->report(function () use ($request, $did): string {
            $session = $this->oauth->client($this->store($request, $did))->refresh();

            return "Refreshed {$session->handle}. The new token lasts until ".now()->setTimestamp($session->expiresAt)->toDateTimeString().' UTC.';
        });
    }

    public function disconnect(Request $request, string $did): RedirectResponse
    {
        return $this->report(function () use ($request, $did): string {
            return $this->oauth->client($this->store($request, $did))->revoke()
                ? 'Disconnected, and ended the session on the server.'
                : 'Disconnected here, but the server did not end the session.';
        });
    }

    /**
     * @param  Closure(): (string|RedirectResponse)  $action
     */
    private function report(Closure $action): RedirectResponse
    {
        try {
            $result = $action();
        } catch (BlueskyException|InvalidStateException|RequestException|ConnectionException|LockTimeoutException $exception) {
            report($exception);
            $result = 'Failed: '.class_basename($exception).' '.$exception->getMessage();
        }

        return $result instanceof RedirectResponse
            ? $result
            : redirect()->route('bluesky.trial.index')->with('result', $result);
    }

    private function store(Request $request, string $did): TrialSessionStore
    {
        return new TrialSessionStore($request->user()->id, $did);
    }
}
