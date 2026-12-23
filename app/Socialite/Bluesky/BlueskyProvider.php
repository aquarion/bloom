<?php

namespace App\Socialite\Bluesky;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\ProviderInterface;
use LogicException;

/**
 * Socialite driver for Bluesky and other atproto accounts.
 *
 * Call forAccount() before redirect(), because the person's handle decides which server they
 * sign in on. The user it returns has a BlueskySession, as $user->session, for the app to keep.
 */
class BlueskyProvider extends AbstractProvider implements ProviderInterface
{
    /**
     * Holds the sign-in in progress. Socialite's own keys are shared by every driver, so
     * using them would let two sign-ins in one browser overwrite each other.
     */
    private const PENDING = 'bluesky_oauth_pending';

    private const LIFETIME_SECONDS = 3600;

    private ?string $account = null;

    public function __construct(
        Request $request,
        private readonly ClientConfig $config,
        private readonly AccountResolver $resolver,
    ) {
        parent::__construct($request, $config->clientId, '', $config->redirectUrl);
    }

    /**
     * @param  string  $account  A handle or DID.
     */
    public function forAccount(string $account): static
    {
        $this->account = $account;

        return $this;
    }

    public function redirect()
    {
        return redirect()->away($this->getAuthUrl($this->getState()));
    }

    /**
     * @param  string  $state
     */
    protected function getAuthUrl($state): string
    {
        if ($this->account === null) {
            throw new LogicException('Call forAccount() before redirecting to Bluesky.');
        }

        $account = $this->resolver->resolve($this->account);
        $key = SigningKey::generate();
        $verifier = $this->getCodeVerifier();

        $requestUri = DpopTransport::post($key, $account->server->pushedAuthorizationEndpoint, fn (): array => [
            'response_type' => 'code',
            'redirect_uri' => $this->config->redirectUrl,
            'scope' => $this->config->scope(),
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'login_hint' => $account->handle,
            ...$this->config->authentication($account->server->issuer),
        ])->throw()->json('request_uri');

        if (! is_string($requestUri) || $requestUri === '') {
            throw new BlueskyException('The authorization server did not accept the sign-in request.');
        }

        // Encrypted because it holds a private key, and apps often store sessions as plain text.
        $this->request->session()->put(self::PENDING, encrypt([
            'state' => $state,
            'verifier' => $verifier,
            'key' => $key->toPem(),
            'did' => $account->did,
            'handle' => $account->handle,
            'pds' => $account->pds,
            'issuer' => $account->server->issuer,
            'token_endpoint' => $account->server->tokenEndpoint,
            'started_at' => now()->timestamp,
        ]));

        return $account->server->authorizationEndpoint.'?'.http_build_query([
            'client_id' => $this->config->clientId,
            'request_uri' => $requestUri,
        ]);
    }

    public function user(): BlueskyUser
    {
        if ($this->user instanceof BlueskyUser) {
            return $this->user;
        }

        $pending = $this->pullPending();

        if ($this->request->input('iss') !== $pending['issuer']) {
            throw new BlueskyException('The answer came from a different authorization server.');
        }

        if ($this->request->has('error')) {
            throw new BlueskyException('Sign-in was not approved: '.$this->request->string('error')->limit(50));
        }

        $tokens = (new TokenEndpoint($this->config))->request(
            $pending['token_endpoint'],
            $pending['issuer'],
            SigningKey::fromPem($pending['key']),
            $pending['did'],
            [
                'grant_type' => 'authorization_code',
                'code' => $this->request->string('code')->toString(),
                'code_verifier' => $pending['verifier'],
                'redirect_uri' => $this->config->redirectUrl,
            ],
        );

        $session = (new BlueskySession(
            did: $pending['did'],
            handle: $pending['handle'],
            pds: $pending['pds'],
            issuer: $pending['issuer'],
            scope: '',
            accessToken: '',
            refreshToken: '',
            expiresAt: 0,
            key: $pending['key'],
        ))->withTokens($tokens);

        /** @var BlueskyUser */
        return $this->userInstance($tokens, ['session' => $session]);
    }

    /**
     * Take the sign-in in progress out of the browser session, so it can only finish once.
     *
     * @return array<string, mixed>
     */
    private function pullPending(): array
    {
        try {
            $pending = decrypt($this->request->session()->pull(self::PENDING, ''));
        } catch (DecryptException) {
            throw new InvalidStateException;
        }

        $state = $this->request->input('state');

        if (! is_string($state) || ! hash_equals($pending['state'], $state)
            || now()->timestamp - $pending['started_at'] > self::LIFETIME_SECONDS) {
            throw new InvalidStateException;
        }

        return $pending;
    }

    /**
     * @param  array{session: BlueskySession}  $user
     */
    protected function mapUserToObject(array $user): BlueskyUser
    {
        return (new BlueskyUser)->setRaw($user)->map([
            'id' => $user['session']->did,
            'nickname' => $user['session']->handle,
            'session' => $user['session'],
        ]);
    }

    protected function getTokenUrl(): string
    {
        throw new LogicException('The token endpoint depends on the account. Use BlueskyClient to refresh a session.');
    }

    /**
     * @param  string  $token
     * @return never
     */
    protected function getUserByToken($token)
    {
        throw new LogicException('A Bluesky token only works with its own key. Use BlueskyClient instead.');
    }
}
