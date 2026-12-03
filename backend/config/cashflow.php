<?php

return [
    'max_date_range_days' => (int) env('CASHFLOW_MAX_DATE_RANGE_DAYS', 366),
    'rate_limits' => [
        'daily_balances_per_minute' => (int) env('DAILY_BALANCE_RATE_LIMIT_PER_MINUTE', 6000),
        'ledger_read_per_minute' => (int) env('LEDGER_READ_RATE_LIMIT_PER_MINUTE', 600),
        'ledger_write_per_minute' => (int) env('LEDGER_WRITE_RATE_LIMIT_PER_MINUTE', 300),
    ],
    'outbox' => [
        'max_attempts' => (int) env('OUTBOX_MAX_ATTEMPTS', 10),
        'poll_interval_seconds' => (int) env('OUTBOX_POLL_INTERVAL_SECONDS', 2),
    ],
];
