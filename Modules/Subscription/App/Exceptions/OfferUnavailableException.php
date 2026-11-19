<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Exceptions;

use RuntimeException;

final class OfferUnavailableException extends RuntimeException
{
    public const CODE = 'offer_unavailable';
}
