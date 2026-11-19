<?php

declare(strict_types=1);

namespace Modules\Order\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum OrderOperationsActor: int
{
    use IntegerEnumNames;

    case PLATFORM = 1;
    case TENANT = 2;
    case VENDOR = 3;
    case CUSTOMER = 4;
    case SYSTEM = 5;
    case UNKNOWN = 6;
}
