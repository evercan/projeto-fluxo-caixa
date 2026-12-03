<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ledger\LedgerEntryStore;
use App\Domain\Ledger\IdempotencyConflict;
use App\Domain\Ledger\LedgerEntry;
use App\Domain\Shared\Page;
use App\Infrastructure\Persistence\Models\IdempotencyRecordModel;
use App\Infrastructure\Persistence\Models\LedgerEntryModel;
use App\Infrastructure\Persistence\Models\OutboxEventModel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EloquentCashflowStore implements LedgerEntryStore
{
    public function register(LedgerEntry $entry, string $idempotencyKey, string $payloadHash): array
    {
        try {
            return DB::transaction(function () use ($entry, $idempotencyKey, $payloadHash): array {
                $existing = IdempotencyRecordModel::query()
                    ->where('account_id', $entry->accountId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    return $this->replay($existing, $payloadHash);
                }

                $model = LedgerEntryModel::query()->create([
                    ...$entry->toArray(),
                    'account_id' => $entry->accountId,
                ]);

                $traceContext = OutboxTraceContext::injectCurrent();

                OutboxEventModel::query()->create([
                    'id' => (string) Str::uuid(),
                    'event_type' => 'LedgerEntryRegistered',
                    'schema_version' => 1,
                    'traceparent' => $traceContext['traceparent'] ?? null,
                    'tracestate' => $traceContext['tracestate'] ?? null,
                    'aggregate_id' => $entry->id,
                    'account_id' => $entry->accountId,
                    'business_date' => $entry->businessDate,
                    'payload' => [
                        'ledger_entry_id' => $entry->id,
                        'account_id' => $entry->accountId,
                        'type' => $entry->type->value,
                        'amount' => $entry->money->amount,
                        'currency' => $entry->money->currency,
                        'business_date' => $entry->businessDate,
                    ],
                ]);

                IdempotencyRecordModel::query()->create([
                    'account_id' => $entry->accountId,
                    'idempotency_key' => $idempotencyKey,
                    'payload_hash' => $payloadHash,
                    'entry_id' => $entry->id,
                ]);

                return ['entry' => $this->entryArray($model), 'replayed' => false];
            }, attempts: 3);
        } catch (QueryException $exception) {
            $existing = IdempotencyRecordModel::query()
                ->where('account_id', $entry->accountId)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing === null) {
                throw $exception;
            }

            return $this->replay($existing, $payloadHash);
        }
    }

    public function listForAccount(
        string $accountId,
        string $from,
        string $to,
        ?string $type,
        int $page,
        int $perPage,
    ): Page {
        $query = LedgerEntryModel::query()
            ->where('account_id', $accountId)
            ->whereBetween('business_date', [$from, $to]);

        if ($type !== null) {
            $query->where('type', $type);
        }

        $total = (clone $query)->count();
        $items = $query->orderByDesc('business_date')
            ->orderByDesc('created_at')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn (LedgerEntryModel $model): array => $this->entryArray($model))
            ->all();

        return new Page($items, $page, $perPage, $total);
    }

    private function replay(IdempotencyRecordModel $record, string $payloadHash): array
    {
        if (! hash_equals((string) $record->payload_hash, $payloadHash)) {
            throw new IdempotencyConflict();
        }

        $entry = LedgerEntryModel::query()->findOrFail($record->entry_id);

        return ['entry' => $this->entryArray($entry), 'replayed' => true];
    }

    /** @return array{id:string,type:string,amount:string,currency:string,business_date:string,description:string,created_at:string} */
    private function entryArray(LedgerEntryModel $model): array
    {
        return [
            'id' => (string) $model->id,
            'type' => (string) $model->type,
            'amount' => (string) $model->amount,
            'currency' => (string) $model->currency,
            'business_date' => $model->business_date->format('Y-m-d'),
            'description' => (string) $model->description,
            'created_at' => $model->created_at->toISOString(),
        ];
    }
}
