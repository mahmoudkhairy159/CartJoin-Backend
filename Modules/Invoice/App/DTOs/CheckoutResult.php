<?php

declare(strict_types=1);

namespace Modules\Invoice\App\DTOs;

use Modules\Invoice\App\Models\Invoice;

/**
 * Outcome of one `CheckoutServiceInterface::checkout()` call.
 *
 * `created` distinguishes a fresh checkout (HTTP 201) from an idempotent
 * replay (HTTP 200). `payment` carries the gateway initiation result — on a
 * replay it is rebuilt from the latest non-failed Payment row so the client
 * can resume. `paymentUnavailable` is true only when the Payment port is not
 * bound at all: the invoice and its orders were committed, but no payment
 * was started (the controller maps this to 503).
 */
final readonly class CheckoutResult
{
    public function __construct(
        public Invoice $invoice,
        public bool $created,
        public ?PaymentInitiationResult $payment,
        public bool $paymentUnavailable = false,
    ) {}
}
