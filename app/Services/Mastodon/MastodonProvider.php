<?php

namespace App\Services\Mastodon;

use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\ProviderInterface;
use Laravel\Socialite\Two\User;
use UnexpectedValueException;

/**
 * Socialite driver for one Mastodon server.
 *
 * Requests go through the Http facade rather than Socialite's own Guzzle client. The server
 * is chosen by the user, so they need the app-wide ban on following redirects.
 */
class MastodonProvider extends AbstractProvider implements ProviderInterface
{
    private const TIMEOUT = 15;

    public const SCOPES = ['read:statuses', 'read:accounts', 'read:follows'];

    protected $scopes = self::SCOPES;

    protected $scopeSeparator = ' ';

    private string $instance = '';

    public function onInstance(string $instance): static
    {
        $this->instance = $instance;

        return $this;
    }

    /**
     * @param  string  $state
     */
    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase("{$this->instance}/oauth/authorize", $state);
    }

    protected function getTokenUrl(): string
    {
        return "{$this->instance}/oauth/token";
    }

    /**
     * @param  string  $code
     * @return array<string, string>
     */
    protected function getTokenFields($code): array
    {
        return [
            ...parent::getTokenFields($code),
            'scope' => $this->formatScopes($this->getScopes(), $this->scopeSeparator),
        ];
    }

    /**
     * @param  string  $code
     * @return array<string, mixed>
     */
    public function getAccessTokenResponse($code): array
    {
        $response = Http::timeout(self::TIMEOUT)
            ->asForm()
            ->acceptJson()
            ->post($this->getTokenUrl(), $this->getTokenFields($code))
            ->throw()
            ->json();

        if (! is_array($response) || empty($response['access_token'])) {
            throw new UnexpectedValueException('The Mastodon server did not return an access token.');
        }

        return $response;
    }

    /**
     * @param  string  $token
     * @return array<string, mixed>
     */
    protected function getUserByToken($token): array
    {
        return Http::timeout(self::TIMEOUT)
            ->withToken($token)
            ->get("{$this->instance}/api/v1/accounts/verify_credentials")
            ->throw()
            ->json();
    }

    /**
     * @param  array<string, mixed>  $user
     */
    protected function mapUserToObject(array $user): User
    {
        $host = parse_url($this->instance, PHP_URL_HOST);

        return (new User)->setRaw($user)->map([
            'id' => $user['id'] ?? null,
            'nickname' => "@{$user['acct']}@{$host}",
        ]);
    }
}
