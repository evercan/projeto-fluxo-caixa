<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

final readonly class LedgerEntry
{
    public function __construct(
        public string $id,
        public string $accountId,
        public EntryType $type,
        public Money $money,
        public string $businessDate,
        public string $description,
        public ?string $createdAt = null,
    ) {
    }

    /** @return array{id:string,type:string,amount:string,currency:string,business_date:string,description:string,created_at:?string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'amount' => $this->money->amount,
            'currency' => $this->money->currency,
            'business_date' => $this->businessDate,
            'description' => $this->description,
            'created_at' => $this->createdAt,
        ];
    }
}
