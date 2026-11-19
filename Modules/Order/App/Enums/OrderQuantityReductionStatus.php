<?php

declare(strict_types=1);

namespace Modules\Order\App\Enums;

enum OrderQuantityReductionStatus: int
{
    case PENDING = 1;
    case SETTLED = 2;
    case ATTENTION = 3;
    case ABANDONED = 4;

    public function wire(): string
    {
        return strtolower($this->name);
    }
}
