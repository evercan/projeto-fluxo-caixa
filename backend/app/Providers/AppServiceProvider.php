<?php

namespace App\Providers;

use App\Application\DailyBalance\DailyBalanceStore;
use App\Application\Identity\AccessTokenVerifier;
use App\Application\Ledger\LedgerEntryStore;
use App\Infrastructure\Observability\LogHttpRequestCompleted;
use App\Infrastructure\Persistence\EloquentCashflowStore;
use App\Infrastructure\Persistence\EloquentDailyBalanceStore;
use App\Infrastructure\Security\OidcAccessTokenVerifier;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(LedgerEntryStore::class, EloquentCashflowStore::class);
        $this->app->bind(DailyBalanceStore::class, EloquentDailyBalanceStore::class);
        $this->app->bind(AccessTokenVerifier::class, OidcAccessTokenVerifier::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(RequestHandled::class, [LogHttpRequestCompleted::class, '__invoke']);

        RateLimiter::for('ledger-read', fn (Request $request): Limit => Limit::perMinute(
            (int) config('cashflow.rate_limits.ledger_read_per_minute', 600),
        )->by((string) $request->attributes->get('account_id', $request->ip())));

        RateLimiter::for('ledger-write', fn (Request $request): Limit => Limit::perMinute(
            (int) config('cashflow.rate_limits.ledger_write_per_minute', 300),
        )->by((string) $request->attributes->get('account_id', $request->ip())));

        RateLimiter::for('daily-balances', fn (Request $request): Limit => Limit::perMinute(
            (int) config('cashflow.rate_limits.daily_balances_per_minute', 6000),
        )->by((string) $request->attributes->get('account_id', $request->ip())));
    }
}
