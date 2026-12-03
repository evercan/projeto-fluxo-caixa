<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Ledger\LedgerEntryStore;
use App\Application\Ledger\RegisterLedgerEntry;
use App\Domain\Ledger\EntryType;
use App\Domain\Ledger\LedgerEntry;
use App\Domain\Shared\Page;
use PHPUnit\Framework\TestCase;

final class RegisterLedgerEntryTest extends TestCase
{
    public function test_it_builds_a_typed_entry_and_hashes_its_payload(): void
    {
        $store = new InMemoryLedgerEntryStore();
        $useCase = new RegisterLedgerEntry($store);

        $result = $useCase->handle(
            'entry-1',
            'account-1',
            'credit',
            '10.25',
            'BRL',
            '2026-12-01',
            'Venda',
            'key-123456789012',
        );

        self::assertSame('entry-1', $store->registeredEntry?->id);
        self::assertSame(EntryType::Credit, $store->registeredEntry?->type);
        self::assertSame('10.25', $store->registeredEntry?->money->amount);
        self::assertSame('account-1', $store->registeredEntry?->accountId);
        self::assertSame('key-123456789012', $store->idempotencyKey);
        self::assertSame(hash('sha256', json_encode([
            'type' => 'credit',
            'amount' => '10.25',
            'currency' => 'BRL',
            'business_date' => '2026-12-01',
            'description' => 'Venda',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), $store->payloadHash);
        self::assertSame(['entry' => ['id' => 'entry-1'], 'replayed' => false], $result);
    }

    public function test_it_rejects_unknown_entry_type_before_persisting(): void
    {
        $store = new InMemoryLedgerEntryStore();
        $useCase = new RegisterLedgerEntry($store);

        $this->expectException(\ValueError::class);
        $useCase->handle('entry-1', 'account-1', 'refund', '10.25', 'BRL', '2026-12-01', 'Estorno', 'key-123456789012');
    }
}

final class InMemoryLedgerEntryStore implements LedgerEntryStore
{
    public ?LedgerEntry $registeredEntry = null;

    public ?string $idempotencyKey = null;

    public ?string $payloadHash = null;

    public function register(LedgerEntry $entry, string $idempotencyKey, string $payloadHash): array
    {
        $this->registeredEntry = $entry;
        $this->idempotencyKey = $idempotencyKey;
        $this->payloadHash = $payloadHash;

        return ['entry' => ['id' => $entry->id], 'replayed' => false];
    }

    public function listForAccount(string $accountId, string $from, string $to, ?string $type, int $page, int $perPage): Page
    {
        return new Page([], $page, $perPage, 0);
    }
}
