<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Exceptions;

use Exception;

/**
 * Thrown when CreditNoteService::issueForRefund() cannot find a parent
 * Invoice for the refund's order (spec Edge Cases — invoicing may be
 * disabled for this tenant). Never rendered to an HTTP response: the only
 * caller is IssueCreditNoteOnRefundSettled, which logs this and returns
 * instead of throwing (a queued listener must not retry-loop forever on a
 * tenant that has invoicing turned off).
 */
class InvoiceNotFoundForRefundException extends Exception
{
    public function __construct(
        public readonly int $refundId,
        public readonly int $orderId,
    ) {
        parent::__construct("No invoice found for order [{$orderId}] while issuing a credit note for refund [{$refundId}].");
    }
}
