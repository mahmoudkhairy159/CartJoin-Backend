<?php

declare(strict_types=1);

namespace Modules\Payment\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum PaymentGatewayProviderCode: int
{
    use IntegerEnumNames;

    case COD = 1;
    case BANK_TRANSFER = 2;
    case PAYMOB = 3;
}
