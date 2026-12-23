<?php

namespace App\Http\Controllers\Social;

use App\Enums\ProviderType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Social\Concerns\CompletesOAuthConnections;
use App\Models\SocialAccount;
use App\Rules\SafeInstanceUrl;
use App\Services\Mastodon\MastodonOAuthService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class MastodonController extends Controller
{
    use CompletesOAuthConnections;

    public function __construct(private MastodonOAuthService $oauth) {}

    public function redirect(Request $request)
    {
        // Clear any stale reauth key so a fresh connect never triggers the reauth path in callback
        $this->forgetReconnect(ProviderType::Mastodon);

        $raw = $request->input('instance_url', '');
        if ($raw && ! str_contains($raw, '://')) {
            $request->merge(['instance_url' => 'https://'.$raw]);
        }

        $request->validate(['instance_url' => 'required|url']);

        $instance = rtrim($request->input('instance_url'), '/');

        $authorizeUrl = $this->startOAuthFlow($instance);

        return Inertia::location($authorizeUrl);
    }

    public function redirectReauth(Request $request, SocialAccount $account)
    {
        Gate::authorize('update', $account);
        abort_if($account->provider !== ProviderType::Mastodon, 403);

        $this->rememberReconnect($account);

        $authorizeUrl = $this->startOAuthFlow($account->instance_url);

        return Inertia::location($authorizeUrl);
    }

    public function callback(Request $request)
    {
        $code = $this->authorizationCode($request, ProviderType::Mastodon);

        $instance = session('mastodon_instance');
        $credentials = $this->oauth->getStoredCredentials($instance);

        $result = $this->oauth->exchangeCode(
            instance: $instance,
            code: $code,
            clientId: $credentials['client_id'],
            clientSecret: $credentials['client_secret'],
            redirectUri: route('mastodon.callback'),
            codeVerifier: session()->pull('mastodon_oauth_code_verifier'),
        );

        return $this->completeConnection($request, ProviderType::Mastodon, $instance, $result);
    }

    public function instances(Request $request): JsonResponse
    {
        $q = strtolower(trim($request->string('q')->toString()));

        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $servers = Cache::get('mastodon_servers_list');

        if ($servers === null) {
            try {
                $response = Http::timeout(5)->get('https://api.joinmastodon.org/servers');
                if ($response->successful()) {
                    $servers = $response->json() ?? [];
                    Cache::put('mastodon_servers_list', $servers, 86400);
                } else {
                    Log::warning('Mastodon server list fetch returned non-success', [
                        'status' => $response->status(),
                    ]);
                    $servers = [];
                }
            } catch (ConnectionException $e) {
                Log::warning('Mastodon server list fetch failed', [
                    'message' => $e->getMessage(),
                ]);
                $servers = [];
            }
        }

        $matches = collect($servers)
            ->filter(fn ($s) => str_contains(strtolower($s['domain'] ?? ''), $q)
                || str_contains(strtolower($s['description'] ?? ''), $q))
            ->take(8)
            ->map(fn ($s) => [
                'name' => $s['domain'] ?? '',
                'description' => trim(str_replace(["\r\n", "\r", "\n"], ' ', $s['description'] ?? '')),
            ])
            ->values();

        return response()->json($matches);
    }

    private function startOAuthFlow(string $instance): string
    {
        $instance = rtrim($instance, '/');

        $this->validateInstanceUrl($instance);

        session(['mastodon_instance' => $instance]);

        try {
            return $this->oauth->getAuthorizeUrl($instance, route('mastodon.callback'));
        } catch (ConnectionException) {
            throw ValidationException::withMessages([
                'instance_url' => 'Could not connect to that Mastodon instance. Check the URL and try again.',
            ]);
        } catch (\Exception $e) {
            Log::error('Unexpected error during Mastodon OAuth setup', [
                'instance' => $instance,
                'exception' => get_class($e),
                'message' => $e->getMessage(),
            ]);
            throw ValidationException::withMessages([
                'instance_url' => 'That doesn\'t appear to be a Mastodon instance.',
            ]);
        }
    }

    private function validateInstanceUrl(string $url): void
    {
        Validator::make(
            ['instance_url' => $url],
            ['instance_url' => [new SafeInstanceUrl]],
            attributes: ['instance_url' => 'instance URL'],
        )->validate();
    }
}
