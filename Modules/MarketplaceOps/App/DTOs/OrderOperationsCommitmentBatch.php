<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\DTOs;

final readonly class OrderOperationsCommitmentBatch
{
    public function __construct(public array $rows, public int $nextAfterId, public bool $hasMore, public array $coverage) {}
}
