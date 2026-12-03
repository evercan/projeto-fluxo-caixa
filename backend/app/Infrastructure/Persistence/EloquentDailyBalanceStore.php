<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\DailyBalance\DailyBalanceStore;
use App\Domain\Shared\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class EloquentDailyBalanceStore implements DailyBalanceStore
{
    public function listForAccount(string $accountId, string $from, string $to, int $page, int $perPage): Page
    {
        $balances = DB::table('daily_balances')
            ->where('account_id', $accountId)
            ->whereBetween('business_date', [$from, $to])
            ->get()
            ->keyBy(fn ($row): string => (string) $row->business_date);

        $pendingRows = DB::table('outbox_events')
            ->where('account_id', $accountId)
            ->whereBetween('business_date', [$from, $to])
            ->whereNull('processed_at')
            ->select('business_date', DB::raw('MIN(created_at) AS first_pending_at'))
            ->groupBy('business_date')
            ->get();

        $itemsByDate = [];
        foreach ($balances as $date => $row) {
            $itemsByDate[$date] = [
                'business_date' => $date,
                'currency' => $row->currency,
                'credits' => (string) $row->credits,
                'debits' => (string) $row->debits,
                'net_balance' => (string) $row->net_balance,
                'updated_at' => Carbon::parse($row->updated_at)->toISOString(),
                'status' => 'current',
            ];
        }

        foreach ($pendingRows as $pending) {
            $date = (string) $pending->business_date;
            if (! isset($itemsByDate[$date])) {
                $itemsByDate[$date] = [
                    'business_date' => $date,
                    'currency' => 'BRL',
                    'credits' => '0.00',
                    'debits' => '0.00',
                    'net_balance' => '0.00',
                    'updated_at' => null,
                    'status' => 'pending',
                ];
            } else {
                $itemsByDate[$date]['status'] = 'pending';
            }
        }

        krsort($itemsByDate);
        $total = count($itemsByDate);
        $items = array_slice(array_values($itemsByDate), ($page - 1) * $perPage, $perPage);

        return new Page($items, $page, $perPage, $total);
    }
}
