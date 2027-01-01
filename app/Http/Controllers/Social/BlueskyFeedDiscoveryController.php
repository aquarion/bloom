<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Services\Bluesky\BlueskyFeedService;
use App\Socialite\Bluesky\SessionRevokedException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BlueskyFeedDiscoveryController extends Controller
{
    public function __construct(private BlueskyFeedService $feeds) {}

    public function index(Request $request)
    {
        $homeAccount = $this->homeAccount($request);

        if ($homeAccount === null) {
            return redirect()->route('connections.edit');
        }

        try {
            $popularFeeds = $this->feeds->searchFeedGenerators($homeAccount, null, 6);
        } catch (RequestException|ConnectionException|SessionRevokedException $exception) {
            // People can still paste a feed's URL.
            report($exception);
            $popularFeeds = [];
        }

        return Inertia::render('settings/bluesky-feeds', [
            'popularFeeds' => $popularFeeds,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function search(Request $request)
    {
        $homeAccount = $this->homeAccount($request);

        abort_if($homeAccount === null, 403);

        $validated = $request->validate([
            'q' => 'nullable|string|max:100',
        ]);

        try {
            $feeds = $this->feeds->searchFeedGenerators($homeAccount, $validated['q'] ?? null, 10);
        } catch (RequestException|ConnectionException|SessionRevokedException $exception) {
            report($exception);

            return response()->json([
                'error' => $homeAccount->auth_failed_at !== null
                    ? "Your account's sign-in has ended. Reconnect it in Connected accounts to search for feeds."
                    : "Your account's server couldn't run that search. Try again in a few minutes.",
            ], 503);
        }

        return response()->json(['feeds' => $feeds]);
    }

    private function homeAccount(Request $request): ?SocialAccount
    {
        return $request->user()->socialAccounts()
            ->where('provider', 'bluesky')
            ->where('feed_type', 'home')
            ->orderBy('id')
            ->first();
    }
}
