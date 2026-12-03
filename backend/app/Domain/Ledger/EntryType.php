<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

enum EntryType: string
{
    case Credit = 'credit';
    case Debit = 'debit';
}
