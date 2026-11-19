<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

use Modules\Core\App\Enums\IntegerEnumNames;

enum ReconciliationKind: int
{
    use IntegerEnumNames;

    case HOSTED_ATTEMPT_UNKNOWN = 1;
    case PAYMENT_EVENT_REVIEW = 2;
    case DECLINE_CLEANUP = 3;
    case DECLINE_INVOICE_FINALIZATION = 4;
    case REFUND_DISPATCH_UNKNOWN = 5;
    case REFUND_EVENT_REVIEW = 6;
    case REFUND_SOURCE_ATTENTION = 7;

    public function area(): string
    {
        return match ($this) {
            self::REFUND_DISPATCH_UNKNOWN, self::REFUND_EVENT_REVIEW, self::REFUND_SOURCE_ATTENTION => 'refund',
            default => 'payment',
        };
    }

    public function isDeclineWork(): bool
    {
        return in_array($this, [self::DECLINE_CLEANUP, self::DECLINE_INVOICE_FINALIZATION], true);
    }
}
