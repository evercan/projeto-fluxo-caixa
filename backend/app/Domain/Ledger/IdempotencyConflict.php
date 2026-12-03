<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use RuntimeException;

final class IdempotencyConflict extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Idempotency-Key was already used with a different request.');
    }
}
