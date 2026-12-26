<?php

namespace App\Socialite\Bluesky;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Finds an account's servers: handle, then DID, then its own server (PDS), then the
 * authorization server that signs it in.
 *
 * Every address comes from outside, so each one goes to $assertSafeUrl before it's contacted.
 */
final readonly class AccountResolver
{
    private const HANDLE = '/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])?$/D';

    private const DID = '/^did:(plc:[a-z0-9]+|web:([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*)$/D';

    private const TIMEOUT = 10;

    /**
     * @param  Closure(string): void  $assertSafeUrl  Throws if the app shouldn't contact this origin.
     * @param  (Closure(string): array<int, string>)|null  $lookupTxt  Returns a name's DNS TXT records.
     */
    public function __construct(private Closure $assertSafeUrl, private ?Closure $lookupTxt = null) {}

    /**
     * Whether this is written like a lowercase handle or a DID. It doesn't check that the account exists.
     */
    public static function isHandleOrDid(string $account): bool
    {
        return preg_match(self::HANDLE, $account) === 1 || preg_match(self::DID, $account) === 1;
    }

    /**
     * @param  string  $account  A handle, with or without the @, or a DID.
     */
    public function resolve(string $account): ResolvedAccount
    {
        $account = strtolower(ltrim(trim($account), '@'));
        $isDid = preg_match(self::DID, $account) === 1;

        if (! $isDid && preg_match(self::HANDLE, $account) !== 1) {
            throw new BlueskyException('That is not a Bluesky handle.');
        }

        $did = $isDid ? $account : $this->didForHandle($account);
        $document = $this->didDocument($did);
        $handle = $this->claimedHandle($document);

        // Anyone can point a handle at someone else's DID, or claim someone else's handle.
        // It only counts when both sides agree.
        if ($handle === null || ($isDid ? $this->didForHandle($handle) !== $did : $handle !== $account)) {
            throw new BlueskyException('That handle and its Bluesky account do not match.');
        }

        $pds = $this->pds($document, $did);

        return new ResolvedAccount($did, $handle, $pds, $this->serverForPds($pds));
    }

    public function authorizationServer(string $issuer): AuthorizationServer
    {
        $metadata = $this->fetch("{$issuer}/.well-known/oauth-authorization-server")->json();

        if (! is_array($metadata) || ($metadata['issuer'] ?? null) !== $issuer) {
            throw new BlueskyException('The authorization server\'s details do not match its address.');
        }

        $endpoint = function (string $name) use ($metadata): string {
            $url = $metadata[$name] ?? null;

            if (! is_string($url)) {
                throw new BlueskyException("The authorization server has no {$name}.");
            }

            $this->assertSafe($url);

            return $url;
        };

        return new AuthorizationServer(
            $issuer,
            $endpoint('authorization_endpoint'),
            $endpoint('token_endpoint'),
            $endpoint('pushed_authorization_request_endpoint'),
            isset($metadata['revocation_endpoint']) ? $endpoint('revocation_endpoint') : null,
        );
    }

    /**
     * Check a stored address again before using it, because its DNS may have changed since.
     */
    public function assertSafe(string $url): void
    {
        ($this->assertSafeUrl)($this->origin($url));
    }

    private function didForHandle(string $handle): string
    {
        $records = array_values(array_filter(
            $this->lookupTxt ? ($this->lookupTxt)("_atproto.{$handle}") : $this->txtRecords("_atproto.{$handle}"),
            fn (string $record): bool => str_starts_with($record, 'did='),
        ));

        if (count($records) > 1) {
            throw new BlueskyException('That handle points at more than one account.');
        }

        try {
            $did = $records === []
                ? trim($this->fetch("https://{$handle}/.well-known/atproto-did")->body())
                : substr($records[0], 4);
        } catch (BlueskyException $exception) {
            // Only an answer that there's nothing there means nobody has the handle.
            throw $exception->getCode() >= 400 && $exception->getCode() < 500
                ? new BlueskyException('Could not find a Bluesky account with that handle.', previous: $exception)
                : $exception;
        }

        if (preg_match(self::DID, $did) !== 1) {
            throw new BlueskyException('That handle does not point at a Bluesky account.');
        }

        return $did;
    }

    /**
     * @return array<string, mixed>
     */
    private function didDocument(string $did): array
    {
        $url = str_starts_with($did, 'did:plc:')
            ? "https://plc.directory/{$did}"
            : 'https://'.substr($did, strlen('did:web:')).'/.well-known/did.json';

        $document = $this->fetch($url)->json();

        if (! is_array($document) || ($document['id'] ?? null) !== $did) {
            throw new BlueskyException('Could not read that account\'s identity.');
        }

        return $document;
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function claimedHandle(array $document): ?string
    {
        foreach ((array) ($document['alsoKnownAs'] ?? []) as $alias) {
            if (is_string($alias) && str_starts_with($alias, 'at://')) {
                $handle = strtolower(substr($alias, 5));

                return preg_match(self::HANDLE, $handle) === 1 ? $handle : null;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function pds(array $document, string $did): string
    {
        foreach ((array) ($document['service'] ?? []) as $service) {
            if (is_array($service)
                && in_array($service['id'] ?? null, ['#atproto_pds', "{$did}#atproto_pds"], true)
                && ($service['type'] ?? null) === 'AtprotoPersonalDataServer'
                && is_string($service['serviceEndpoint'] ?? null)) {
                return $this->origin($service['serviceEndpoint']);
            }
        }

        throw new BlueskyException('That account has no server.');
    }

    private function serverForPds(string $pds): AuthorizationServer
    {
        $servers = $this->fetch("{$pds}/.well-known/oauth-protected-resource")->json('authorization_servers');

        if (! is_array($servers) || count($servers) !== 1 || ! is_string($servers[0] ?? null)) {
            throw new BlueskyException('That account\'s server does not support signing in this way.');
        }

        return $this->authorizationServer($this->origin($servers[0]));
    }

    private function fetch(string $url): Response
    {
        $this->assertSafe($url);

        try {
            $response = Http::timeout(self::TIMEOUT)->withoutRedirecting()->get($url);
        } catch (ConnectionException $exception) {
            throw new BlueskyException('Could not reach '.parse_url($url, PHP_URL_HOST).'.', previous: $exception);
        }

        if ($response->status() !== 200) {
            throw new BlueskyException(
                parse_url($url, PHP_URL_HOST)." answered with {$response->status()}.",
                $response->status(),
            );
        }

        return $response;
    }

    /**
     * Reduce a URL to its scheme and host, refusing anything a server's address shouldn't have.
     */
    private function origin(string $url): string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new BlueskyException('That account points at an address that is not allowed.');
        }

        return 'https://'.strtolower($parts['host']);
    }

    /**
     * @return array<int, string>
     */
    private function txtRecords(string $name): array
    {
        return array_column(@dns_get_record($name, DNS_TXT) ?: [], 'txt');
    }
}
