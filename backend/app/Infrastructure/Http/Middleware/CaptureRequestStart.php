<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

final class CaptureRequestStart
{
    public function handle(Request $request, Closure $next): mixed
    {
        $request->attributes->set('observability_started_at_ns', hrtime(true));

        return $next($request);
    }
}
