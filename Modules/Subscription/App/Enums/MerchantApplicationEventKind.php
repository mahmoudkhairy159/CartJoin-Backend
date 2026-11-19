<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum MerchantApplicationEventKind: int
{
    use IntegerEnumNames;

    case SUBMITTED = 1;
    case REJECTED = 2;
    case PROVISIONED = 3;
}
