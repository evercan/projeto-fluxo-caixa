<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

final class IdempotencyRecordModel extends Model
{
    protected $table = 'idempotency_records';

    public $timestamps = false;

    protected $fillable = ['account_id', 'idempotency_key', 'payload_hash', 'entry_id'];
}
