<?php

declare(strict_types=1);

namespace Modules\Core\App\Enums;

enum ImportJobStatus: int
{
    use IntegerEnumNames;

    case QUEUED = 1;
    case PREVIEWING = 2;
    case PROCESSING = 3;
    case COMPLETED = 4;
    case FAILED = 5;
    case CANCELLED = 6;
}
