<?php

declare(strict_types=1);

namespace Modules\Order\App\DTOs;

/** Internal, allowlisted source page. Aggregate coverage totals occur on page one only. */
final readonly class OrderOperationsBatch
{
    public function __construct(
        public array $rows,
        public int $nextAfterId,
        public bool $hasMore,
        public array $coverage,
    ) {}

    public function toArray(): array
    {
        return ['rows' => $this->rows, 'next_after_id' => $this->nextAfterId,
            'has_more' => $this->hasMore, 'coverage' => $this->coverage];
    }
}
