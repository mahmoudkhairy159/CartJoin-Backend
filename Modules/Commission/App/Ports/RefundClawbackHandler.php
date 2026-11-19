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
 * Refund's durable consumer can publish after settlement commits. Availability
 * and statement close can also replay proved succeeded lines. The action owns
 * the tenant posting lock, commits the fee changes together and dispatches
 * their events after commit.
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
