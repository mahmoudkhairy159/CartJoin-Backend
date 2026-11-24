<?php

declare(strict_types=1);

namespace Modules\Core\App\Enums;

enum QueueOperationStatus: int
{
    use IntegerEnumNames;

    case QUEUED = 1;
    case RUNNING = 2;
    case RETRYING = 3;
    case HANDLED = 4;
    case FAILED = 5;
}
