<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class ObservabilityMetricsController
{
    public function __invoke(): Response
    {
        $outbox = DB::table('outbox_events')
            ->selectRaw(<<<'SQL'
                COUNT(*) FILTER (WHERE processed_at IS NULL AND dead_lettered_at IS NULL) AS pending_events,
                COALESCE(EXTRACT(EPOCH FROM (NOW() - MIN(created_at) FILTER (
                    WHERE processed_at IS NULL AND dead_lettered_at IS NULL
                ))), 0) AS oldest_pending_age_seconds,
                COUNT(*) FILTER (WHERE dead_lettered_at IS NOT NULL) AS dead_letter_events,
                COUNT(*) FILTER (WHERE processed_at IS NOT NULL) AS processed_events,
                COALESCE(SUM(attempts), 0) AS retry_attempts,
                COALESCE(MAX(EXTRACT(EPOCH FROM processed_at)), 0) AS last_processed_timestamp_seconds
            SQL)
            ->first();

        $metrics = [
            '# HELP cashflow_outbox_pending_events Events waiting to be processed by the outbox worker.',
            '# TYPE cashflow_outbox_pending_events gauge',
            'cashflow_outbox_pending_events '.(int) $outbox->pending_events,
            '# HELP cashflow_outbox_oldest_pending_age_seconds Age of the oldest unprocessed outbox event.',
            '# TYPE cashflow_outbox_oldest_pending_age_seconds gauge',
            'cashflow_outbox_oldest_pending_age_seconds '.(float) $outbox->oldest_pending_age_seconds,
            '# HELP cashflow_outbox_dead_letter_events Events currently in dead-letter state.',
            '# TYPE cashflow_outbox_dead_letter_events gauge',
            'cashflow_outbox_dead_letter_events '.(int) $outbox->dead_letter_events,
            '# HELP cashflow_outbox_retry_attempts Current sum of recorded attempts across outbox events.',
            '# TYPE cashflow_outbox_retry_attempts gauge',
            'cashflow_outbox_retry_attempts '.(int) $outbox->retry_attempts,
            '# HELP cashflow_outbox_processed_events_total Events currently marked as processed.',
            '# TYPE cashflow_outbox_processed_events_total counter',
            'cashflow_outbox_processed_events_total '.(int) $outbox->processed_events,
            '# HELP cashflow_outbox_last_processed_timestamp_seconds Unix timestamp of the latest processed event.',
            '# TYPE cashflow_outbox_last_processed_timestamp_seconds gauge',
            'cashflow_outbox_last_processed_timestamp_seconds '.(float) $outbox->last_processed_timestamp_seconds,
        ];

        return response(implode("\n", $metrics)."\n")
            ->header('Content-Type', 'text/plain; version=0.0.4; charset=utf-8');
    }
}
