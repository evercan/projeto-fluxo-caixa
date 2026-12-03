<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Identity\AccessTokenVerifier;
use App\Application\Identity\IdentityProviderUnavailable;
use App\Application\Identity\InvalidAccessToken;
use App\Application\Identity\VerifiedIdentity;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use JsonException;
use Throwable;

final class OidcAccessTokenVerifier implements AccessTokenVerifier
{
    public function verify(string $token): VerifiedIdentity
    {
        $issuer = (string) config('oidc.issuer');
        $audience = (string) config('oidc.audience');
        $jwksUrl = (string) config('oidc.jwks_url');

        if ($issuer === '' || $audience === '' || $jwksUrl === '') {
            throw new IdentityProviderUnavailable('OIDC is not configured.');
        }

        $header = $this->readHeader($token);
        if (($header['alg'] ?? null) !== 'RS256' || ! is_string($header['kid'] ?? null)) {
            throw new InvalidAccessToken('Unsupported token header.');
        }

        JWT::$leeway = max(0, (int) config('oidc.clock_skew_seconds', 30));

        try {
            $keySet = $this->keySet($jwksUrl);
            if (! isset($keySet[$header['kid']])) {
                Cache::forget($this->cacheKey($jwksUrl));
                $keySet = $this->keySet($jwksUrl);
            }

            $claims = JWT::decode($token, $keySet);
        } catch (ConnectionException $exception) {
            throw new IdentityProviderUnavailable('The identity provider could not be reached.', previous: $exception);
        } catch (RequestException $exception) {
            throw new IdentityProviderUnavailable('The identity provider returned an error.', previous: $exception);
        } catch (InvalidAccessToken|IdentityProviderUnavailable $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new InvalidAccessToken('The access token is invalid.', previous: $exception);
        }

        $claimValues = (array) $claims;
        $tokenAudience = $claimValues['aud'] ?? null;
        $audienceMatches = is_string($tokenAudience)
            ? hash_equals($audience, $tokenAudience)
            : (is_array($tokenAudience) && in_array($audience, $tokenAudience, true));

        if (! is_string($claimValues['iss'] ?? null)
            || ! hash_equals($issuer, $claimValues['iss'])
            || ! $audienceMatches
            || ! is_numeric($claimValues['exp'] ?? null)
            || ! is_string($claimValues['sub'] ?? null)
            || $claimValues['sub'] === '') {
            throw new InvalidAccessToken('Required token claims are invalid.');
        }

        $accountClaim = (string) config('oidc.account_claim', 'account_id');
        $accountId = $claimValues[$accountClaim] ?? null;
        if (! is_string($accountId) || ! preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $accountId,
        )) {
            throw new InvalidAccessToken('The account claim is missing or invalid.');
        }

        $scopes = $claimValues['scope'] ?? $claimValues['scp'] ?? [];
        if (is_string($scopes)) {
            $scopes = preg_split('/\s+/', trim($scopes), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        if (! is_array($scopes)) {
            throw new InvalidAccessToken('The token scopes are invalid.');
        }

        return new VerifiedIdentity($claimValues['sub'], $accountId, array_values($scopes), $claimValues);
    }

    /** @return array<string,mixed> */
    private function readHeader(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new InvalidAccessToken('Malformed access token.');
        }

        $encoded = strtr($parts[0], '-_', '+/');
        $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
        $decoded = base64_decode($encoded, true);
        if ($decoded === false) {
            throw new InvalidAccessToken('Malformed access token header.');
        }

        try {
            $header = json_decode($decoded, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidAccessToken('Malformed access token header.', previous: $exception);
        }

        if (! is_array($header)) {
            throw new InvalidAccessToken('Malformed access token header.');
        }

        return $header;
    }

    /** @return array<string,Key> */
    private function keySet(string $jwksUrl): array
    {
        $jwks = Cache::remember(
            $this->cacheKey($jwksUrl),
            now()->addSeconds(max(30, (int) config('oidc.jwks_cache_seconds', 300))),
            function () use ($jwksUrl): array {
                $response = Http::acceptJson()->timeout(3)->get($jwksUrl)->throw();
                $keys = $response->json('keys');

                if (! is_array($keys) || $keys === []) {
                    throw new IdentityProviderUnavailable('The identity provider returned an invalid JWKS.');
                }

                return ['keys' => $keys];
            },
        );

        $jwks['keys'] = array_values(array_filter($jwks['keys'] ?? [], static function (array $key): bool {
            return ($key['kty'] ?? null) === 'RSA'
                && (($key['use'] ?? 'sig') === 'sig')
                && in_array($key['alg'] ?? 'RS256', ['RS256'], true);
        }));

        try {
            return JWK::parseKeySet($jwks, 'RS256');
        } catch (Throwable $exception) {
            throw new IdentityProviderUnavailable('The identity provider JWKS could not be parsed.', previous: $exception);
        }
    }

    private function cacheKey(string $jwksUrl): string
    {
        return 'oidc:jwks:'.hash('sha256', $jwksUrl);
    }
}
