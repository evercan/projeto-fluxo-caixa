<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class CorrelationId
{
    public function handle(Request $request, Closure $next): mixed
    {
        $incoming = $request->header('X-Correlation-ID');
        $correlationId = is_string($incoming) && preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $incoming)
            ? $incoming
            : (string) Str::uuid();

        $request->attributes->set('correlation_id', $correlationId);
        Log::withContext(['correlation_id' => $correlationId]);

        $response = $next($request);
        $response->headers->set('X-Correlation-ID', $correlationId);

        return $response;
    }
}
