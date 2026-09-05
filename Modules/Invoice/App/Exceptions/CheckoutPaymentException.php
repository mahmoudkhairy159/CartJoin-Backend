<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Exceptions;

use Modules\Invoice\App\Models\Invoice;
use RuntimeException;

/**
 * Payment initiation failed AFTER the checkout transaction committed (e.g.
 * no gateway configured for the tenant, unknown provider). The invoice and
 * its orders persist in `issued` / `pending`; the buyer retries payment via
 * the user pay endpoint. Carries the invoice so the controller can echo its
 * id back alongside the gateway's message.
 */
class CheckoutPaymentException extends RuntimeException
{
    public function __construct(
        public readonly Invoice $invoice,
        string $message,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 422, $previous);
    }
}
