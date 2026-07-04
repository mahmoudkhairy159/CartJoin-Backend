<?php

declare(strict_types=1);

namespace Modules\Cart\App\Exceptions;

use RuntimeException;

/**
 * Thrown when a lazy-resolved optional port (Coupon / Shipping) cannot be
 * resolved out of the container — i.e. the backing module has not shipped a
 * binding yet. Controllers map this to a 422 "feature-unavailable" response
 * rather than a 500.
 */
class FeatureUnavailableException extends RuntimeException
{
    public function __construct(
        public readonly string $feature,
        string $message = ''
    ) {
        parent::__construct($message ?: "The '{$feature}' feature is not available right now.");
    }
}
