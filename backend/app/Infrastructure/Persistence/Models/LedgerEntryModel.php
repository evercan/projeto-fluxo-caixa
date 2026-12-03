<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

final class LedgerEntryModel extends Model
{
    protected $table = 'ledger_entries';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id', 'account_id', 'type', 'amount', 'currency', 'business_date', 'description',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'business_date' => 'date:Y-m-d',
        ];
    }
}
