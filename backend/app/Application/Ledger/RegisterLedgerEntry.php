<?php

declare(strict_types=1);

namespace App\Application\Ledger;

use App\Domain\Ledger\EntryType;
use App\Domain\Ledger\LedgerEntry;
use App\Domain\Ledger\Money;

final readonly class RegisterLedgerEntry
{
    public function __construct(private LedgerEntryStore $entries)
    {
    }

    /** @return array{entry:array,replayed:bool} */
    public function handle(
        string $id,
        string $accountId,
        string $type,
        string $amount,
        string $currency,
        string $businessDate,
        string $description,
        string $idempotencyKey,
    ): array {
        $entry = new LedgerEntry(
            id: $id,
            accountId: $accountId,
            type: EntryType::from($type),
            money: Money::fromDecimal($amount, $currency),
            businessDate: $businessDate,
            description: $description,
        );

        $payloadHash = hash('sha256', json_encode([
            'type' => $type,
            'amount' => $amount,
            'currency' => $currency,
            'business_date' => $businessDate,
            'description' => $description,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return $this->entries->register($entry, $idempotencyKey, $payloadHash);
    }
}
