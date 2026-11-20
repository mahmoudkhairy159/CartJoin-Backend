<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * BE-2 item 4: the invoice cannot be credited yet.
 *
 * `$retryable` distinguishes the two cases:
 *  - retryable (invoice still DRAFT/ISSUED/PARTIALLY_PAID — e.g. the
 *    mark-paid listener hasn't landed yet): the queued listener MUST
 *    rethrow so the queue retries with backoff; the credit note is issued
 *    once the paid status lands.
 *  - not retryable (the refund itself isn't settled, or the invoice is in
 *    a terminal state): a permanent condition the listener logs and drops.
 */
class InvoiceNotCreditableException extends Exception
{
    public function __construct(string $message, public readonly bool $retryable = true)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'statusCode' => 422,
            'errors' => [
                'status' => [$this->getMessage()],
            ],
        ], 422);
    }
}
