<?php

declare(strict_types=1);

namespace Modules\Commission\App\Ports;

use Modules\Commission\App\Actions\ReverseCommissionAction;
use Modules\Commission\App\Contracts\CommissionClawbackPortInterface;
use Modules\Refund\App\Models\Refund;

/**
 * Bound to the container key 'commission.refund-clawback' — the exact key
 * RefundService::attemptCommissionClawback() resolves (research.md R3).
 *
 * RefundService calls handle(Refund) inside the refund's own DB transaction
 * (markSucceeded/settle), so we open NO outer transaction here. Each line
 * reversal runs in its own nested transaction (DB::transaction supports
 * savepoints).
 *
 * Events are dispatched via ::dispatch(), which (because the listener is
 * ShouldQueue with $afterCommit) are deferred until the outer refund
 * transaction commits.
 */
final class RefundClawbackHandler implements CommissionClawbackPortInterface
{
    public function __construct(
        private readonly ReverseCommissionAction $reverseAction,
    ) {}

    public function handle(Refund $refund): void
    {
        $refund->loadMissing('items');

        $this->reverseAction->execute($refund);
    }
}
