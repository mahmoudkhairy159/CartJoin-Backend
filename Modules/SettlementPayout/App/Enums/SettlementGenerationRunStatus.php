<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

enum SettlementGenerationRunStatus: int
{
    case QUEUED = 1;
    case COMPLETED = 2;
    case NO_ACTIVITY = 3;
    case BLOCKED = 4;
    case FAILED = 5;

    public function wireName(): string
    {
        return strtolower($this->name);
    }
}
