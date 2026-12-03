<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Identity\VerifiedIdentity;
use App\Application\Ledger\ListLedgerEntries;
use App\Application\Ledger\RegisterLedgerEntry;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class LedgerEntryController
{
    public function __construct(
        private RegisterLedgerEntry $registerLedgerEntry,
        private ListLedgerEntries $listLedgerEntries,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $this->validateDateFilters($request, allowType: true);
        $type = $filters['type'] ?? null;
        $page = $this->listLedgerEntries->handle(
            $this->identity($request)->accountId,
            $filters['from'],
            $filters['to'],
            $type,
            (int) ($filters['page'] ?? 1),
            (int) ($filters['per_page'] ?? 25),
        );

        return response()->json($page->toArray());
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'type' => ['required', Rule::in(['credit', 'debit'])],
            'amount' => ['required', 'string', 'regex:/^(0|[1-9][0-9]{0,11})\.[0-9]{2}$/', 'not_in:0.00'],
            'currency' => ['required', Rule::in(['BRL'])],
            'business_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'min:1', 'max:240'],
        ]);

        $idempotencyKey = $request->header('Idempotency-Key');
        $keyValidation = Validator::make(
            ['idempotency_key' => $idempotencyKey],
            ['idempotency_key' => ['required', 'string', 'min:16', 'max:128', 'regex:/^[A-Za-z0-9._:-]+$/']],
        );
        if ($keyValidation->fails()) {
            throw new ValidationException($keyValidation);
        }

        $result = $this->registerLedgerEntry->handle(
            id: (string) Str::uuid(),
            accountId: $this->identity($request)->accountId,
            type: $input['type'],
            amount: $input['amount'],
            currency: $input['currency'],
            businessDate: $input['business_date'],
            description: $input['description'],
            idempotencyKey: $idempotencyKey,
        );

        return response()->json([
            'data' => $result['entry'],
            'consolidation_status' => 'pending',
        ], 201);
    }

    /** @return array<string,mixed> */
    private function validateDateFilters(Request $request, bool $allowType): array
    {
        $rules = [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
        if ($allowType) {
            $rules['type'] = ['sometimes', Rule::in(['credit', 'debit'])];
        }

        $filters = $request->validate($rules);
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $filters['from']);
        $to = DateTimeImmutable::createFromFormat('!Y-m-d', $filters['to']);
        $days = (int) $from->diff($to)->format('%a');

        if ($days + 1 > (int) config('cashflow.max_date_range_days', 366)) {
            throw ValidationException::withMessages([
                'to' => ['The requested date range exceeds the allowed limit.'],
            ]);
        }

        return $filters;
    }

    private function identity(Request $request): VerifiedIdentity
    {
        $identity = $request->attributes->get('identity');
        abort_unless($identity instanceof VerifiedIdentity, 401, 'A valid access token is required.');

        return $identity;
    }
}
