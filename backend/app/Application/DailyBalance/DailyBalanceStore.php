<?php

declare(strict_types=1);

namespace App\Application\DailyBalance;

use App\Domain\Shared\Page;

interface DailyBalanceStore
{
    public function listForAccount(string $accountId, string $from, string $to, int $page, int $perPage): Page;
}
