<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Identity\AccessTokenVerifier;
use App\Application\Identity\VerifiedIdentity;
use App\Application\DailyBalance\DailyBalanceStore;
use App\Application\Ledger\LedgerEntryStore;
use App\Domain\Ledger\LedgerEntry;
use Mockery;
use Tests\TestCase;

final class RegisterLedgerEntryApiTest extends TestCase
{
    private const ACCOUNT_ID = '8f420048-04bf-4a2c-a1de-65ebdb115515';

    public function test_it_registers_a_credit_for_the_account_in_the_verified_token(): void
    {
        $this->bindIdentity(['ledger:write']);
        $store = Mockery::mock(LedgerEntryStore::class);
        $store->shouldReceive('register')
            ->once()
            ->withArgs(fn (LedgerEntry $entry, string $key, string $hash): bool => $entry->accountId === self::ACCOUNT_ID
                && $entry->type->value === 'credit'
                && $entry->money->amount === '12.34'
                && $key === 'request-123456789012'
                && strlen($hash) === 64)
            ->andReturn([
                'entry' => [
                    'id' => 'entry-1', 'type' => 'credit', 'amount' => '12.34', 'currency' => 'BRL',
                    'business_date' => '2026-12-01', 'description' => 'Venda', 'created_at' => '2026-12-01T12:00:00Z',
                ],
                'replayed' => false,
            ]);
        $this->app->instance(LedgerEntryStore::class, $store);

        $this->withToken('valid-token')->postJson('/api/v1/entries', [
            'type' => 'credit',
            'amount' => '12.34',
            'currency' => 'BRL',
            'business_date' => '2026-12-01',
            'description' => 'Venda',
        ], ['Idempotency-Key' => 'request-123456789012'])
            ->assertCreated()
            ->assertJsonPath('data.type', 'credit')
            ->assertJsonPath('consolidation_status', 'pending');
    }

    public function test_it_rejects_invalid_amount_without_persisting(): void
    {
        $this->bindIdentity(['ledger:write']);
        $store = Mockery::mock(LedgerEntryStore::class);
        $store->shouldNotReceive('register');
        $this->app->instance(LedgerEntryStore::class, $store);

        $this->withToken('valid-token')->postJson('/api/v1/entries', [
            'type' => 'debit',
            'amount' => '0.00',
            'currency' => 'BRL',
            'business_date' => '2026-12-01',
            'description' => 'Compra',
        ])->assertUnprocessable()
            ->assertJsonPath('status', 422);
    }

    public function test_it_requires_an_idempotency_key_for_writes(): void
    {
        $this->bindIdentity(['ledger:write']);
        $store = Mockery::mock(LedgerEntryStore::class);
        $store->shouldNotReceive('register');
        $this->app->instance(LedgerEntryStore::class, $store);

        $this->withToken('valid-token')->postJson('/api/v1/entries', [
            'type' => 'debit',
            'amount' => '1.00',
            'currency' => 'BRL',
            'business_date' => '2026-12-01',
            'description' => 'Compra',
        ])->assertUnprocessable()
            ->assertJsonPath('status', 422);
    }

    public function test_it_denies_write_when_token_lacks_required_scope(): void
    {
        $this->bindIdentity(['ledger:read']);

        $this->withToken('valid-token')->postJson('/api/v1/entries', [])->assertForbidden();
    }

    public function test_it_denies_daily_balance_read_when_token_lacks_scope(): void
    {
        $this->bindIdentity(['ledger:read']);
        $store = Mockery::mock(DailyBalanceStore::class);
        $store->shouldNotReceive('listForAccount');
        $this->app->instance(DailyBalanceStore::class, $store);

        $this->withToken('valid-token')
            ->getJson('/api/v1/daily-balances?from=2026-12-01&to=2026-12-02')
            ->assertForbidden();
    }

    /** @param list<string> $scopes */
    private function bindIdentity(array $scopes): void
    {
        $verifier = Mockery::mock(AccessTokenVerifier::class);
        $verifier->shouldReceive('verify')->with('valid-token')->andReturn(new VerifiedIdentity(
            subject: 'merchant-user',
            accountId: self::ACCOUNT_ID,
            scopes: $scopes,
            claims: [],
        ));
        $this->app->instance(AccessTokenVerifier::class, $verifier);
    }
}
