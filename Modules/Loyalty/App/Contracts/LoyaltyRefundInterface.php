<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

use Modules\Loyalty\App\DTOs\RefundLoyaltyResult;
use Modules\Loyalty\App\DTOs\SuccessfulRefundData;

/**
 * Producer-owned contract consumed by Refund listeners. Restores redemption
 * value and reverses earned points from persisted refund item allocations.
 */
interface LoyaltyRefundInterface
{
    public function applySuccessfulRefund(SuccessfulRefundData $data): RefundLoyaltyResult;
}
