<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Exceptions;

/**
 * Thrown when an idempotency/source key is reused with conflicting parameters.
 * Prior semantically-identical requests return their original result; a
 * conflicting reuse throws this to surface the mismatch.
 */
final class IdempotencyConflictException extends LoyaltyException
{
    protected int $statusCode = 409;

    public function __construct(string $message = 'Idempotency key conflicts with a prior request.')
    {
        parent::__construct($message);
        $this->translationKey = 'duplicate_idempotency';
    }
}
