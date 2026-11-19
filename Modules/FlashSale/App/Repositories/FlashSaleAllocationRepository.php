<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\FlashSale\App\Enums\FlashSaleAllocationStatus as Status;
use Modules\FlashSale\App\Models\FlashSaleAllocation;

final class FlashSaleAllocationRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return FlashSaleAllocation::class;
    }

    public function inTenant(int $tenantId): Builder
    {
        return FlashSaleAllocation::query()->where('tenant_id', $tenantId);
    }

    public function heldInTenant(int $tenantId): Builder
    {
        return $this->inTenant($tenantId)->whereIn('status', [Status::HELD->value, Status::COD_ACCEPTED->value]);
    }
}
