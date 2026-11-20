<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Enums;

enum GiftCardWorkStatus: int
{
    case QUEUED = 1;
    case RUNNING = 2;
    case SUCCEEDED = 3;
    case FAILED = 4;

    use GiftCardEnumHelpers;
}
