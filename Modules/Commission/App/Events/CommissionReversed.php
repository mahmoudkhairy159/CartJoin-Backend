<?php

declare(strict_types=1);

namespace Modules\Commission\App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CommissionReversed implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $adjustmentId,
        public readonly int $tenantId,
        public readonly int $commissionId,
        public readonly ?int $refundId,
        public readonly string $reversalAmount,
    ) {}
}
