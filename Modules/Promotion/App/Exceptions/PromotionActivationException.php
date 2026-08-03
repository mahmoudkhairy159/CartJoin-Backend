<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Exceptions;

use RuntimeException;

/**
 * A promotion could not be activated because it is not in the draft state.
 *
 * Distinct from PromotionOverlapException (which reports a conflicting
 * sibling); both are business-rule violations and surface as 422, not 500.
 */
class PromotionActivationException extends RuntimeException
{
    public function __construct(?string $message = null)
    {
        parent::__construct(
            $message ?? __('promotion::app.promotions.activate-invalid-status'),
            422,
        );
    }
}
