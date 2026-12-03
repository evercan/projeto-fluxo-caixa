<?php

use App\Infrastructure\Persistence\OutboxProcessor;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('outbox:work {--once}', function (OutboxProcessor $processor): int {
    $this->info('Outbox worker started.');

    do {
        $processed = $processor->processNext();
        if (! $processed && ! $this->option('once')) {
            sleep(max(1, (int) config('cashflow.outbox.poll_interval_seconds', 2)));
        }
    } while (! $this->option('once'));

    return 0;
})->purpose('Process pending daily balance outbox events');

Artisan::command('outbox:requeue-dead-letter {eventId?}', function (?string $eventId = null): int {
    $query = DB::table('outbox_events')->whereNotNull('dead_lettered_at');
    if ($eventId !== null) {
        $query->where('id', $eventId);
    }

    $count = $query->update([
        'attempts' => 0,
        'available_at' => now(),
        'processed_at' => null,
        'dead_lettered_at' => null,
        'last_error' => null,
    ]);

    $this->info("Requeued {$count} dead-letter event(s).");

    return 0;
})->purpose('Requeue dead-lettered outbox events for processing');

Artisan::command('outbox:health', function (): int {
    DB::select('select 1');
    $this->info('ready');

    return 0;
})->purpose('Check worker database connectivity');
