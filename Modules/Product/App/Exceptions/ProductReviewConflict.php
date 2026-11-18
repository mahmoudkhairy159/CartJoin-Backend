<?php

declare(strict_types=1);

namespace Modules\Product\App\Exceptions;

final class ProductReviewConflict extends \RuntimeException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 409);
    }
}
