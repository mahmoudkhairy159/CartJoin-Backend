<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum BostaRemittanceStatus: int
{
    use IntegerEnumNames;

    case ATTENTION = 1;
    case MATCHED = 2;
}
