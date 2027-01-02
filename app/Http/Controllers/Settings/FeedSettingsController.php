<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FeedSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/feed', [
            'preferences' => $request->user()->getPreferences(),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'max_age_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'mute_words' => ['nullable', 'array'],
            'mute_words.*' => ['string', 'max:100'],
            'cw_behavior' => ['required', Rule::in(['skip', 'blur', 'show'])],
            'sensitive_media_behavior' => ['required', Rule::in(['skip', 'blur', 'show'])],
            'cw_label_whitelist' => ['nullable', 'array'],
            'cw_label_whitelist.*' => [Rule::in(['adult', 'graphic', 'safety', 'generic'])],
            'cw_author_whitelist' => ['nullable', 'array'],
            'cw_author_whitelist.*' => ['string', 'max:255'],
            'reduce_motion' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $prefs = $user->getPreferences();
        $prefs['mute_words'] = $validated['mute_words'] ?? [];
        $prefs['cw_behavior'] = $validated['cw_behavior'];
        $prefs['sensitive_media_behavior'] = $validated['sensitive_media_behavior'];
        $prefs['cw_label_whitelist'] = $validated['cw_label_whitelist'] ?? [];
        $prefs['reduce_motion'] = $validated['reduce_motion'] ?? null;
        if (array_key_exists('cw_author_whitelist', $validated)) {
            $prefs['cw_author_whitelist'] = $validated['cw_author_whitelist'] ?? [];
        }
        if (array_key_exists('max_age_days', $validated)) {
            $prefs['max_age_days'] = $validated['max_age_days'];
        }
        $user->feed_preferences = $prefs;

        if (! $user->save()) {
            return back()->withErrors(['general' => 'Failed to save settings. Please try again.']);
        }

        return redirect()->route('feed.settings.edit')->with('status', 'feed-settings-updated');
    }

    /**
     * Persists a single author-level CW reveal from the feed so it stays revealed
     * on future visits, without disturbing the immersive feed page's own state —
     * called via a plain fetch from useCwState, not an Inertia visit.
     */
    public function whitelistAuthor(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'author_handle' => ['required', 'string', 'max:255'],
        ]);

        $this->mergeIntoWhitelist($request, 'cw_author_whitelist', [$validated['author_handle']]);

        return response()->json(null, 204);
    }

    /**
     * Persists an "Always" reveal from the feed: the content warning categories of the
     * revealed post join cw_label_whitelist, so future posts carrying only those
     * categories skip the overlay. Called via a plain fetch from useCwState.
     */
    public function whitelistCwCategories(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => [Rule::in(['adult', 'graphic', 'safety', 'generic'])],
        ]);

        $this->mergeIntoWhitelist($request, 'cw_label_whitelist', $validated['categories']);

        return response()->json(null, 204);
    }

    /**
     * Remembers which mode the feed was last played in, so that /feed can open it.
     * The page calls this once it's showing, rather than the feed routes saving it,
     * because the menu prefetches both modes before either is chosen.
     */
    public function rememberMode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in(['standard', 'sequential'])],
        ]);

        $this->changePreference($request, 'last_feed_mode', fn (): string => $validated['mode']);

        return response()->json(null, 204);
    }

    /**
     * @param  array<int, string>  $additions
     */
    private function mergeIntoWhitelist(Request $request, string $preferenceKey, array $additions): void
    {
        $this->changePreference(
            $request,
            $preferenceKey,
            fn (?array $whitelist): array => array_values(array_unique([...($whitelist ?? []), ...$additions])),
        );
    }

    /**
     * Re-reads the user row under a lock before changing one preference. They all
     * share a column, so without it the last of two near-simultaneous writes would undo the other.
     *
     * @param  Closure(mixed): mixed  $change  Given the stored value, returns the new one.
     */
    private function changePreference(Request $request, string $preferenceKey, Closure $change): void
    {
        DB::transaction(function () use ($request, $preferenceKey, $change): void {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->getKey());
            $stored = $user->getPreference($preferenceKey);
            $changed = $change($stored);

            if ($changed !== $stored) {
                // Not setPreference(), which also stores every default. This runs for everyone who
                // opens the feed, so a later change to a default would never reach them.
                $user->feed_preferences = [...($user->feed_preferences ?? []), $preferenceKey => $changed];
                $user->saveOrFail();
            }
        });
    }

    public function updateAccount(Request $request, SocialAccount $account): RedirectResponse
    {
        Gate::authorize('update', $account);

        $validated = $request->validate([
            'max_posts' => ['required', 'integer', 'min:1', 'max:100'],
            'max_age_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $account->feed_settings = array_merge($account->getPreferences(), [
            'max_posts' => $validated['max_posts'],
            'max_age_days' => $validated['max_age_days'] ?? null,
        ]);

        if (! $account->save()) {
            return back()->withErrors(['general' => 'Failed to save account settings. Please try again.']);
        }

        return redirect()->route('connections.edit')->with('status', 'account-feed-settings-updated');
    }
}
