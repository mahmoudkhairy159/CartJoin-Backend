<?php

declare(strict_types=1);

namespace Modules\Commission\App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched after the capture transaction commits. Scalar ids only — no
 * serialized Eloquent model, so a queue consumer re-resolves from the DB.
 */
class OrderItemCommissionCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $commissionId,
        public readonly int $tenantId,
        public readonly int $orderItemId,
        public readonly int $vendorId,
        public readonly int $currencyId,
    ) {}
}
