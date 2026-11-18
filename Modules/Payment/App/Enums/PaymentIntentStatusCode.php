<?php

declare(strict_types=1);

namespace Modules\Payment\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum PaymentIntentStatusCode: int
{
    use IntegerEnumNames;

    case PENDING = 1;
    case REQUIRES_ACTION = 2;
    case PROCESSING = 3;
    case SUCCEEDED = 4;
    case FAILED = 5;
    case CANCELLED = 6;
}
