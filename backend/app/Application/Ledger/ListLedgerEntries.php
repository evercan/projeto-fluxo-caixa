<?php

declare(strict_types=1);

namespace App\Application\Ledger;

use App\Domain\Shared\Page;

final readonly class ListLedgerEntries
{
    public function __construct(private LedgerEntryStore $entries)
    {
    }

    public function handle(
        string $accountId,
        string $from,
        string $to,
        ?string $type,
        int $page,
        int $perPage,
    ): Page {
        return $this->entries->listForAccount($accountId, $from, $to, $type, $page, $perPage);
    }
}
