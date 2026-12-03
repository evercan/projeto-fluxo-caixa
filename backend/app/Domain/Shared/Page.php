<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/** @template T @param list<T> $data */
final readonly class Page
{
    public function __construct(
        public array $data,
        public int $currentPage,
        public int $perPage,
        public int $total,
    ) {
    }

    /** @return array{data: array, meta: array{current_page:int,per_page:int,total:int}} */
    public function toArray(): array
    {
        return [
            'data' => $this->data,
            'meta' => [
                'current_page' => $this->currentPage,
                'per_page' => $this->perPage,
                'total' => $this->total,
            ],
        ];
    }
}
