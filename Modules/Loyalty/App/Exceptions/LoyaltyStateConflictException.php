<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Exceptions;

/**
 * Thrown on an invalid status transition or stale policy checksum.
 * Renders as 409 conflict with no mutation.
 */
final class LoyaltyStateConflictException extends LoyaltyException
{
    protected int $statusCode = 409;

    public static function for(string $translationKey): self
    {
        $instance = new self(trans('loyalty::app.'.$translationKey));
        $instance->translationKey = $translationKey;

        return $instance;
    }
}
