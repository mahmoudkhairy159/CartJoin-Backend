<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

enum StatementExportStatus: int
{
    case QUEUED = 1;
    case PROCESSING = 2;
    case READY = 3;
    case FAILED = 4;

    public function wireName(): string
    {
        return strtolower($this->name);
    }
}
