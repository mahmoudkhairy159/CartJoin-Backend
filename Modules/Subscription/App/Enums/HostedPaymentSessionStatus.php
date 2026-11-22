<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum HostedPaymentSessionStatus: int
{
    use IntegerEnumNames;

    case STARTING = 1;
    case READY = 2;
    case REVIEW = 3;
}
