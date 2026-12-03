<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use InvalidArgumentException;

final readonly class Money
{
    private function __construct(public string $amount, public string $currency)
    {
    }

    public static function fromDecimal(string $amount, string $currency): self
    {
        if (! preg_match('/^(0|[1-9][0-9]{0,11})\.[0-9]{2}$/D', $amount)) {
            throw new InvalidArgumentException('Amount must use a positive decimal with two places.');
        }

        if ($amount === '0.00') {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        if ($currency !== 'BRL') {
            throw new InvalidArgumentException('Unsupported currency.');
        }

        return new self($amount, $currency);
    }
}
