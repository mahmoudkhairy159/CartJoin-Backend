<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum BostaStatementEntryType: int
{
    use IntegerEnumNames;

    case COLLECTION = 1;
    case TRANSFER = 2;
    case FEE = 3;
    case ADJUSTMENT = 4;
}
