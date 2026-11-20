<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Enums;

enum GiftCardCaseKind: int
{
    case RECONCILIATION = 1;
    case SECURITY = 2;

    use GiftCardEnumHelpers;
}
