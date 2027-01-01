<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Inertia\Inertia;
use Inertia\Response;

class FeedController extends Controller
{
    /**
     * Opens the mode this browser played last. The page sets the cookie itself (see
     * useFeedModeTip), because the menu prefetches both modes before either is chosen.
     */
    public function index(Request $request): RedirectResponse
    {
        return redirect()->route(
            $request->cookie('feed_mode') === 'sequential' ? 'feed.keep-up' : 'feed.loop',
        );
    }

    /**
     * "Loop recent" in the menu.
     */
    public function loop(Request $request): Response
    {
        return $this->renderFeed($request, 'standard');
    }

    /**
     * "Keep up" in the menu: the same page, playing the latest posts oldest first and
     * then staying live.
     */
    public function keepUp(Request $request): Response
    {
        return $this->renderFeed($request, 'sequential');
    }

    /**
     * @param  'standard'|'sequential'  $mode
     */
    private function renderFeed(Request $request, string $mode): Response
    {
        $user = $request->user();
        $user->loadMissing('socialAccounts');

        return Inertia::render('feed', [
            'mode' => $mode,
            // Cheap (no provider API calls) — sent eagerly so the frontend can
            // immediately fire one request per account (see FeedAccountController)
            // instead of waiting on a single all-accounts fetch.
            'accounts' => $user->socialAccounts->map(fn ($account) => ['id' => $account->id])->values(),
            'feedBufferSize' => Config::get('feed.buffer_size', 200),
            'debugEnabled' => Config::get('app.debug', false),
            'cwBehavior' => $user->getPreference('cw_behavior', 'blur'),
            'sensitiveMediaBehavior' => $user->getPreference('sensitive_media_behavior', 'blur'),
            'cwAuthorWhitelist' => $user->getPreference('cw_author_whitelist', []),
            'cwLabelWhitelist' => $user->getPreference('cw_label_whitelist', []),
            'reduceMotion' => $user->getPreference('reduce_motion'),
        ]);
    }
}
