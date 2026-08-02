<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Exceptions;

use Modules\Promotion\App\Models\Promotion;
use RuntimeException;

class PromotionOverlapException extends RuntimeException
{
    public function __construct(
        private readonly Promotion $conflictingPromotion,
    ) {
        parent::__construct(
            sprintf(
                'Cannot activate: overlaps with non-stackable promotion "%s" (ID: %d) in the same priority window.',
                $conflictingPromotion->name,
                $conflictingPromotion->id,
            ),
            422,
        );
    }

    public function getConflictingPromotion(): Promotion
    {
        return $this->conflictingPromotion;
    }
}
