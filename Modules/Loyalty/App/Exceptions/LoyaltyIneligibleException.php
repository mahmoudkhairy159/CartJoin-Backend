<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Exceptions;

/**
 * Thrown when an entity/operation is ineligible for loyalty (wrong status,
 * wrong currency, insufficient points, cap/minimum/increment violation).
 * Renders as 422 with a field-specific safe reason.
 */
final class LoyaltyIneligibleException extends LoyaltyException
{
    protected int $statusCode = 422;

    public static function for(string $translationKey, ?string $field = null): self
    {
        $instance = new self(trans('loyalty::app.'.$translationKey));
        $instance->translationKey = $translationKey;

        return $instance;
    }
}
