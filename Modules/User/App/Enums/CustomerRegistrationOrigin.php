<?php

declare(strict_types=1);

namespace Modules\User\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum CustomerRegistrationOrigin: int
{
    use IntegerEnumNames;
    case STORE = 1;
    case PLATFORM = 2;
    case UNKNOWN = 3;
}
