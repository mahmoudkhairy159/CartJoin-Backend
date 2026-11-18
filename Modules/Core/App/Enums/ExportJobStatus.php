<?php

declare(strict_types=1);

namespace Modules\Core\App\Enums;

enum ExportJobStatus: int
{
    use IntegerEnumNames;

    case QUEUED = 1;
    case PROCESSING = 2;
    case COMPLETED = 3;
    case FAILED = 4;
    case EXPIRED = 5;
}
