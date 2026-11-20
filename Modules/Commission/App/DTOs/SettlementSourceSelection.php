<?php

declare(strict_types=1);

namespace Modules\Commission\App\DTOs;

use Illuminate\Database\Query\Builder;

final readonly class SettlementSourceSelection
{
    public function __construct(public Builder $postedRefundItems, public Builder $postedManualAdjustments) {}
}
