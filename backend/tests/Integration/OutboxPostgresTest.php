<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Application\Identity\AccessTokenVerifier;
use App\Application\Identity\VerifiedIdentity;
use App\Infrastructure\Persistence\OutboxProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Trace\SpanContext;
use OpenTelemetry\API\Trace\TraceFlags;
use Tests\TestCase;

final class OutboxPostgresTest extends TestCase
{
    use RefreshDatabase;

    private const ACCOUNT_A = '8f420048-04bf-4a2c-a1de-65ebdb115515';

    private const ACCOUNT_B = 'e95f2943-3df4-4b2d-85aa-2a4aa990df45';

    public function test_write_succeeds_while_worker_is_stopped_and_replay_consolidates_once(): void
    {
        $this->bindIdentity(self::ACCOUNT_A, ['ledger:write', 'balances:read']);
        $payload = [
            'type' => 'credit',
            'amount' => '12.34',
            'currency' => 'BRL',
            'business_date' => '2026-12-01',
            'description' => 'Venda de teste',
        ];

        $traceScope = Span::wrap(SpanContext::create(
            '0123456789abcdef0123456789abcdef',
            '0123456789abcdef',
            TraceFlags::SAMPLED,
        ))->activate();
        try {
            $firstResponse = $this->withToken('postgres-test-token')->postJson('/api/v1/entries', $payload, [
                'Idempotency-Key' => 'postgres-integration-intent-0001',
            ])->assertCreated();
        } finally {
            $traceScope->detach();
        }
        $replayResponse = $this->withToken('postgres-test-token')->postJson('/api/v1/entries', $payload, [
            'Idempotency-Key' => 'postgres-integration-intent-0001',
        ])->assertCreated();

        self::assertSame($firstResponse->json('data.id'), $replayResponse->json('data.id'));
        self::assertSame(1, DB::table('ledger_entries')->where('account_id', self::ACCOUNT_A)->count());
        self::assertSame(1, DB::table('outbox_events')->where('account_id', self::ACCOUNT_A)->count());
        self::assertSame(1, (int) DB::table('outbox_events')->value('schema_version'));
        self::assertSame(
            '00-0123456789abcdef0123456789abcdef-0123456789abcdef-01',
            DB::table('outbox_events')->value('traceparent'),
        );
        self::assertSame(0, DB::table('daily_balances')->count());

        DB::table('outbox_events')->where('account_id', self::ACCOUNT_A)->update([
            'available_at' => now()->subMinute(),
        ]);

        $this->withToken('postgres-test-token')
            ->getJson('/api/v1/daily-balances?from=2026-12-01&to=2026-12-01')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.updated_at', null);

        $processor = $this->app->make(OutboxProcessor::class);
        self::assertTrue($processor->processNext());
        self::assertFalse($processor->processNext());

        $balance = DB::table('daily_balances')->where('account_id', self::ACCOUNT_A)->first();
        self::assertNotNull($balance);
        self::assertSame('12.34', $balance->credits);
        self::assertSame('0.00', $balance->debits);
        self::assertSame('12.34', $balance->net_balance);
        self::assertNotNull(DB::table('outbox_events')->value('processed_at'));
    }

    public function test_reusing_an_idempotency_key_with_a_different_payload_conflicts(): void
    {
        $this->bindIdentity(self::ACCOUNT_A, ['ledger:write']);
        $headers = ['Idempotency-Key' => 'postgres-conflict-intent-00001'];
        $payload = [
            'type' => 'credit',
            'amount' => '12.34',
            'currency' => 'BRL',
            'business_date' => '2026-12-01',
            'description' => 'Venda de teste',
        ];

        $this->withToken('postgres-test-token')->postJson('/api/v1/entries', $payload, $headers)
            ->assertCreated();

        $this->withToken('postgres-test-token')->postJson('/api/v1/entries', [
            ...$payload,
            'amount' => '99.99',
        ], $headers)->assertConflict();

        self::assertSame(1, DB::table('ledger_entries')->where('account_id', self::ACCOUNT_A)->count());
        self::assertSame(1, DB::table('outbox_events')->where('account_id', self::ACCOUNT_A)->count());
    }

    public function test_dead_letter_event_can_be_requeued_and_processed(): void
    {
        $this->bindIdentity(self::ACCOUNT_A, ['ledger:write']);
        $this->withToken('postgres-test-token')->postJson('/api/v1/entries', [
            'type' => 'credit',
            'amount' => '8.00',
            'currency' => 'BRL',
            'business_date' => '2026-12-01',
            'description' => 'Venda recuperável',
        ], ['Idempotency-Key' => 'postgres-dead-letter-intent-001'])->assertCreated();

        $eventId = (string) DB::table('outbox_events')->value('id');
        DB::table('outbox_events')->where('id', $eventId)->update([
            'event_type' => 'UnsupportedEvent',
            'available_at' => now()->subMinute(),
        ]);
        config(['cashflow.outbox.max_attempts' => 1]);

        self::assertTrue($this->app->make(OutboxProcessor::class)->processNext());
        self::assertNotNull(DB::table('outbox_events')->where('id', $eventId)->value('dead_lettered_at'));
        self::assertSame(0, DB::table('daily_balances')->count());

        $this->artisan('outbox:requeue-dead-letter', ['eventId' => $eventId])->assertExitCode(0);
        self::assertNull(DB::table('outbox_events')->where('id', $eventId)->value('dead_lettered_at'));

        DB::table('outbox_events')->where('id', $eventId)->update([
            'event_type' => 'LedgerEntryRegistered',
            'available_at' => now()->subMinute(),
        ]);
        self::assertTrue($this->app->make(OutboxProcessor::class)->processNext());
        self::assertSame('8.00', DB::table('daily_balances')->value('credits'));
    }

    public function test_daily_balance_query_never_returns_another_accounts_rows(): void
    {
        $this->bindIdentity(self::ACCOUNT_A, ['balances:read']);
        DB::table('daily_balances')->insert([
            'account_id' => self::ACCOUNT_B,
            'business_date' => '2026-12-01',
            'currency' => 'BRL',
            'credits' => '999.00',
            'debits' => '0.00',
            'net_balance' => '999.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withToken('postgres-test-token')
            ->getJson('/api/v1/daily-balances?from=2026-12-01&to=2026-12-01')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_outbox_insert_failure_rolls_back_the_ledger_entry(): void
    {
        $this->bindIdentity(self::ACCOUNT_A, ['ledger:write']);
        DB::statement("ALTER TABLE outbox_events ADD CONSTRAINT reject_test_event CHECK (event_type <> 'LedgerEntryRegistered')");

        $this->withToken('postgres-test-token')->postJson('/api/v1/entries', [
            'type' => 'debit',
            'amount' => '4.50',
            'currency' => 'BRL',
            'business_date' => '2026-12-01',
            'description' => 'Compra de teste',
        ], ['Idempotency-Key' => 'postgres-atomic-intent-000001'])
            ->assertInternalServerError()
            ->assertJsonPath('status', 500);

        self::assertSame(0, DB::table('ledger_entries')->count());
        self::assertSame(0, DB::table('outbox_events')->count());
        self::assertSame(0, DB::table('idempotency_records')->count());
    }

    /** @param list<string> $scopes */
    private function bindIdentity(string $accountId, array $scopes): void
    {
        $verifier = Mockery::mock(AccessTokenVerifier::class);
        $verifier->shouldReceive('verify')->with('postgres-test-token')->andReturn(new VerifiedIdentity(
            subject: 'postgres-integration-user',
            accountId: $accountId,
            scopes: $scopes,
            claims: [],
        ));
        $this->app->instance(AccessTokenVerifier::class, $verifier);
    }
}
