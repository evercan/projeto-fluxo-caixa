<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

final class OutboxEventModel extends Model
{
    protected $table = 'outbox_events';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'id', 'event_type', 'schema_version', 'aggregate_id', 'account_id', 'business_date', 'payload',
        'traceparent', 'tracestate',
        'attempts', 'available_at', 'processed_at', 'dead_lettered_at', 'last_error', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'business_date' => 'date:Y-m-d',
            'available_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
            'dead_lettered_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
