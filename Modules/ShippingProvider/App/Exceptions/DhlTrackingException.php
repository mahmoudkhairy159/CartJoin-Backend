<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Exceptions;

use RuntimeException;

final class DhlTrackingException extends RuntimeException
{
    public function __construct(public readonly int $statusCode, string $translationKey)
    {
        parent::__construct(__($translationKey));
    }
}
