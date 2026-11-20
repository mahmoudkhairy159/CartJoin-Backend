<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Filters;

use EloquentFilter\ModelFilter;

class PayoutReconciliationEntryFilter extends ModelFilter
{
    public function status(int $value): self
    {
        return $this->where('status', $value);
    }

    public function entryType(int $value): self
    {
        return $this->where('entry_type', $value);
    }
}
