<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\DailyBalance\ListDailyBalances;
use App\Application\Identity\VerifiedIdentity;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class DailyBalanceController
{
    public function __construct(private ListDailyBalances $listDailyBalances)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $filters['from']);
        $to = DateTimeImmutable::createFromFormat('!Y-m-d', $filters['to']);
        if ((int) $from->diff($to)->format('%a') + 1 > (int) config('cashflow.max_date_range_days', 366)) {
            throw ValidationException::withMessages([
                'to' => ['The requested date range exceeds the allowed limit.'],
            ]);
        }

        $identity = $request->attributes->get('identity');
        abort_unless($identity instanceof VerifiedIdentity, 401, 'A valid access token is required.');

        $page = $this->listDailyBalances->handle(
            $identity->accountId,
            $filters['from'],
            $filters['to'],
            (int) ($filters['page'] ?? 1),
            (int) ($filters['per_page'] ?? 31),
        );

        return response()->json($page->toArray());
    }
}
