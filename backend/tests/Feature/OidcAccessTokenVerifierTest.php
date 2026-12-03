<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Identity\IdentityProviderUnavailable;
use App\Application\Identity\InvalidAccessToken;
use App\Application\Identity\VerifiedIdentity;
use App\Infrastructure\Security\OidcAccessTokenVerifier;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

final class OidcAccessTokenVerifierTest extends TestCase
{
    private const ISSUER = 'https://identity.example.test/realms/fluxo';

    private const AUDIENCE = 'fluxo-caixa-api';

    private const JWKS_URL = 'https://identity.example.test/realms/fluxo/protocol/openid-connect/certs';

    private const ACCOUNT_ID = '8f420048-04bf-4a2c-a1de-65ebdb115515';

    private OpenSSLAsymmetricKey $privateKey;

    /** @var array<string,string> */
    private array $jwk;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'oidc.issuer' => self::ISSUER,
            'oidc.audience' => self::AUDIENCE,
            'oidc.jwks_url' => self::JWKS_URL,
            'oidc.account_claim' => 'account_id',
            'oidc.clock_skew_seconds' => 0,
            'oidc.jwks_cache_seconds' => 300,
        ]);
        Cache::flush();

        $privateKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        self::assertNotFalse($privateKey);
        $this->privateKey = $privateKey;
        $details = openssl_pkey_get_details($privateKey);
        self::assertIsArray($details);

        $this->jwk = [
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => 'test-signing-key',
            'n' => $this->base64UrlEncode($details['rsa']['n']),
            'e' => $this->base64UrlEncode($details['rsa']['e']),
        ];

    }

    public function test_it_verifies_signature_required_claims_account_and_scopes(): void
    {
        $this->fakeJwks();

        $identity = (new OidcAccessTokenVerifier())->verify($this->token());

        self::assertInstanceOf(VerifiedIdentity::class, $identity);
        self::assertSame('merchant-user', $identity->subject);
        self::assertSame(self::ACCOUNT_ID, $identity->accountId);
        self::assertSame(['ledger:read', 'balances:read'], $identity->scopes);
        Http::assertSentCount(1);
    }

    public function test_it_rejects_a_token_with_the_wrong_audience(): void
    {
        $this->fakeJwks();
        $this->expectException(InvalidAccessToken::class);

        (new OidcAccessTokenVerifier())->verify($this->token(['aud' => 'another-api']));
    }

    public function test_it_rejects_a_token_with_an_invalid_signature(): void
    {
        $this->fakeJwks();
        $otherPrivateKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        self::assertNotFalse($otherPrivateKey);
        $this->expectException(InvalidAccessToken::class);

        (new OidcAccessTokenVerifier())->verify($this->token([], $otherPrivateKey));
    }

    public function test_it_rejects_a_token_with_an_invalid_account_claim(): void
    {
        $this->fakeJwks();
        $this->expectException(InvalidAccessToken::class);

        (new OidcAccessTokenVerifier())->verify($this->token(['account_id' => 'not-a-uuid']));
    }

    public function test_it_fails_closed_when_the_jwks_endpoint_is_unavailable(): void
    {
        Cache::flush();
        Http::fake([self::JWKS_URL => Http::response([], 503)]);
        $this->expectException(IdentityProviderUnavailable::class);

        (new OidcAccessTokenVerifier())->verify($this->token());
    }

    private function fakeJwks(): void
    {
        Http::fake([self::JWKS_URL => Http::response(['keys' => [$this->jwk]], 200)]);
    }

    /** @param array<string,mixed> $overrides */
    private function token(array $overrides = [], ?OpenSSLAsymmetricKey $signingKey = null): string
    {
        $claims = array_replace([
            'iss' => self::ISSUER,
            'aud' => self::AUDIENCE,
            'exp' => now()->addMinutes(5)->timestamp,
            'sub' => 'merchant-user',
            'account_id' => self::ACCOUNT_ID,
            'scope' => 'ledger:read balances:read',
        ], $overrides);

        return JWT::encode($claims, $signingKey ?? $this->privateKey, 'RS256', 'test-signing-key');
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
