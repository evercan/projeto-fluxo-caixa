<?php

declare(strict_types=1);

namespace App\Application\DailyBalance;

use App\Domain\Shared\Page;

final readonly class ListDailyBalances
{
    public function __construct(private DailyBalanceStore $balances)
    {
    }

    public function handle(string $accountId, string $from, string $to, int $page, int $perPage): Page
    {
        return $this->balances->listForAccount($accountId, $from, $to, $page, $perPage);
    }
}
