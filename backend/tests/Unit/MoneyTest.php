<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Ledger\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_it_preserves_exact_decimal_amount_and_currency(): void
    {
        $money = Money::fromDecimal('120000000000.01', 'BRL');

        self::assertSame('120000000000.01', $money->amount);
        self::assertSame('BRL', $money->currency);
    }

    #[DataProvider('invalidAmounts')]
    public function test_it_rejects_invalid_or_zero_amounts(string $amount): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromDecimal($amount, 'BRL');
    }

    public static function invalidAmounts(): array
    {
        return [
            'zero' => ['0.00'],
            'negative' => ['-1.00'],
            'missing decimals' => ['1'],
            'one decimal place' => ['1.0'],
            'three decimal places' => ['1.000'],
            'leading zero' => ['01.00'],
            'too many integer digits' => ['1000000000000.00'],
        ];
    }

    public function test_it_rejects_unsupported_currency(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromDecimal('1.00', 'USD');
    }
}
