<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

use Modules\Refund\App\Models\Refund;

/**
 * The port Refund's RefundService already calls (research.md R3).
 *
 * RefundService::attemptCommissionClawback() resolves the container key
 * 'commission.refund-clawback' and calls handle(Refund). Commission binds
 * this interface to RefundClawbackHandler under that exact key.
 */
interface CommissionClawbackPortInterface
{
    public function handle(Refund $refund): void;
}
