<?php

use App\Domain\Ledger\IdempotencyConflict;
use App\Infrastructure\Http\Middleware\AuthenticateOidc;
use App\Infrastructure\Http\Middleware\CaptureRequestStart;
use App\Infrastructure\Http\Middleware\CorrelationId;
use App\Infrastructure\Http\Middleware\RequireScope;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: null,
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'oidc' => AuthenticateOidc::class,
            'scope' => RequireScope::class,
        ]);

        $middleware->append(CorrelationId::class);
        $middleware->append(CaptureRequestStart::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (QueryException $exception): bool {
            Log::error('Database operation failed.', [
                'exception_class' => $exception::class,
                'correlation_id' => request()->attributes->get('correlation_id'),
            ]);

            return false;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = match (true) {
                $exception instanceof ValidationException => 422,
                $exception instanceof IdempotencyConflict => 409,
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };

            $title = match ($status) {
                401 => 'Unauthorized',
                403 => 'Forbidden',
                404 => 'Not Found',
                409 => 'Conflict',
                422 => 'Unprocessable Content',
                429 => 'Too Many Requests',
                503 => 'Service Unavailable',
                default => $status >= 500 ? 'Internal Server Error' : 'Request Failed',
            };

            $problem = [
                'type' => 'about:blank',
                'title' => $title,
                'status' => $status,
                'instance' => '/'.$request->path(),
                'correlation_id' => $request->attributes->get('correlation_id'),
            ];

            if ($exception instanceof ValidationException) {
                $problem['detail'] = 'One or more fields are invalid.';
                $problem['errors'] = $exception->errors();
            } elseif ($status < 500 && $exception->getMessage() !== '') {
                $problem['detail'] = $exception->getMessage();
            } elseif ($status >= 500) {
                $problem['detail'] = 'The request could not be completed.';
            }

            $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
            $headers['Content-Type'] = 'application/problem+json';

            return response()->json($problem, $status, $headers);
        });
    })->create();
