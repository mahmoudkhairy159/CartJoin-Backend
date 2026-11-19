<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\SettlementPayout\App\Enums\SettlementExceptionStatus;

final class SettlementFinanceExceptionFilter extends ModelFilter
{
    protected $drop_id = false;

    public function vendorId(int $id): static
    {
        return $this->where('vendor_id', $id);
    }

    public function currencyId(int $id): static
    {
        return $this->where('currency_id', $id);
    }

    public function status(string $status): static
    {
        return $this->where('status', SettlementExceptionStatus::fromKey($status)->value);
    }
}
