<?php

declare(strict_types=1);

namespace Modules\Refund\App\Exceptions;

use Exception;

/**
 * BE-4 integrity guard marker: Σ(held refunded on a payment) would exceed
 * the captured amount, so the transition into SUCCEEDED must not proceed.
 * Internal control flow only — the service layer catches it, opens a
 * reconciliation case in its own (committed) transaction, and leaves the
 * refund untouched instead of surfacing this to HTTP.
 */
class RefundCeilingViolationException extends Exception {}
