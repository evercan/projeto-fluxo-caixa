<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Log;

final class LogHttpRequestCompleted
{
    public function __invoke(RequestHandled $event): void
    {
        $request = $event->request;
        $startedAt = $request->attributes->get('observability_started_at_ns');
        $route = $request->route();

        if (! is_int($startedAt) || ! $request->is('api/*') || $route?->getName() === 'observability.metrics') {
            return;
        }

        $routeName = $route?->getName() ?? $route?->uri() ?? 'unmatched';
        $trafficClass = match (true) {
            str_starts_with($routeName, 'health.') => 'probe',
            in_array($routeName, [
                'ledger.entries.index',
                'ledger.entries.store',
                'daily-balances.index',
            ], true) => 'business',
            default => 'system',
        };

        Log::info('http.api.request.completed', [
            'event' => 'http.api.request.completed',
            'service' => 'fluxo-caixa-api',
            'method' => $request->method(),
            'route' => $routeName,
            'status_code' => $event->response->getStatusCode(),
            'duration_ms' => round((hrtime(true) - $startedAt) / 1_000_000, 3),
            'traffic_class' => $trafficClass,
            'correlation_id' => $request->attributes->get('correlation_id'),
        ]);
    }
}
