<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum ShoppingMeasurementActor: int
{
    use IntegerEnumNames;
    case ANONYMOUS = 1;
    case GUEST = 2;
    case AUTHENTICATED = 3;
}
