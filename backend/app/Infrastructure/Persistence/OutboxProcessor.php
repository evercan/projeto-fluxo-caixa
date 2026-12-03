<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class OutboxProcessor
{
    public function processNext(): bool
    {
        $eventId = null;

        try {
            return DB::transaction(function () use (&$eventId): bool {
                $event = DB::table('outbox_events')
                    ->whereNull('processed_at')
                    ->whereNull('dead_lettered_at')
                    ->whereRaw('available_at <= CURRENT_TIMESTAMP')
                    ->orderBy('created_at')
                    ->lock('for update skip locked')
                    ->first();

                if ($event === null) {
                    return false;
                }

                $eventId = (string) $event->id;
                if ($event->event_type !== 'LedgerEntryRegistered' || (int) $event->schema_version !== 1) {
                    throw new \UnexpectedValueException('Unsupported outbox event type or schema version.');
                }

                $payload = is_array($event->payload)
                    ? $event->payload
                    : json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR);
                $amount = (string) $payload['amount'];
                $credit = $payload['type'] === 'credit' ? $amount : '0.00';
                $debit = $payload['type'] === 'debit' ? $amount : '0.00';
                $net = $payload['type'] === 'credit' ? $amount : '-'.$amount;

                DB::statement(
                    <<<'SQL'
                    INSERT INTO daily_balances
                        (account_id, business_date, currency, credits, debits, net_balance, created_at, updated_at)
                    VALUES
                        (?, ?, ?, CAST(? AS NUMERIC), CAST(? AS NUMERIC), CAST(? AS NUMERIC), NOW(), NOW())
                    ON CONFLICT (account_id, business_date, currency)
                    DO UPDATE SET
                        credits = daily_balances.credits + EXCLUDED.credits,
                        debits = daily_balances.debits + EXCLUDED.debits,
                        net_balance = daily_balances.net_balance + EXCLUDED.net_balance,
                        updated_at = NOW()
                    SQL,
                    [$event->account_id, $event->business_date, $payload['currency'], $credit, $debit, $net],
                );

                DB::table('outbox_events')->where('id', $event->id)->update([
                    'processed_at' => now(),
                    'last_error' => null,
                ]);

                return true;
            });
        } catch (Throwable $exception) {
            $this->recordFailure($eventId, $exception);

            return $eventId !== null;
        }
    }

    private function recordFailure(?string $eventId, Throwable $exception): void
    {
        if ($eventId === null) {
            Log::error('Outbox transaction failed before selecting an event.', [
                'exception' => $exception::class,
            ]);

            return;
        }

        $event = DB::table('outbox_events')
            ->where('id', $eventId)
            ->whereNull('processed_at')
            ->whereNull('dead_lettered_at')
            ->first();

        if ($event === null) {
            return;
        }

        $attempts = (int) $event->attempts + 1;
        $maxAttempts = max(1, (int) config('cashflow.outbox.max_attempts', 10));
        $deadLettered = $attempts >= $maxAttempts;
        $delay = min(300, 2 ** min($attempts, 8));

        DB::table('outbox_events')->where('id', $eventId)->whereNull('processed_at')->update([
            'attempts' => $attempts,
            'available_at' => now()->addSeconds($delay),
            'dead_lettered_at' => $deadLettered ? now() : null,
            'last_error' => mb_substr($exception->getMessage(), 0, 2000),
        ]);

        Log::warning('Outbox event processing failed.', [
            'event_id' => $eventId,
            'attempts' => $attempts,
            'dead_lettered' => $deadLettered,
            'exception' => $exception::class,
        ]);
    }
}
