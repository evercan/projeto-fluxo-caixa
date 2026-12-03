<?php

declare(strict_types=1);

namespace App\Application\Ledger;

use App\Domain\Ledger\LedgerEntry;
use App\Domain\Shared\Page;

interface LedgerEntryStore
{
    /** @return array{entry:array,replayed:bool} */
    public function register(LedgerEntry $entry, string $idempotencyKey, string $payloadHash): array;

    public function listForAccount(
        string $accountId,
        string $from,
        string $to,
        ?string $type,
        int $page,
        int $perPage,
    ): Page;
}
