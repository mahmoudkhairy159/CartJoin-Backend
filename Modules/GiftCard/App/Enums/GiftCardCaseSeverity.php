<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Enums;

enum GiftCardCaseSeverity: int
{
    case LOW = 1;
    case MEDIUM = 2;
    case HIGH = 3;

    use GiftCardEnumHelpers;
}
