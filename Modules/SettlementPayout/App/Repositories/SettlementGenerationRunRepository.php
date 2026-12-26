<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationRunRepositoryInterface;
use Modules\SettlementPayout\App\Models\SettlementGenerationRun;

final class SettlementGenerationRunRepository extends CustomBaseRepository implements SettlementGenerationRunRepositoryInterface
{
    public function model(): string
    {
        return SettlementGenerationRun::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function forWindow(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): ?SettlementGenerationRun
    {
        return SettlementGenerationRun::where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)->where('period_start', $from)->where('period_end', $to)->first();
    }

    public function forTenant(int $tenantId, int $id): SettlementGenerationRun
    {
        return SettlementGenerationRun::where('tenant_id', $tenantId)->findOrFail($id);
    }

    public function createRun(array $attributes): SettlementGenerationRun
    {
        return SettlementGenerationRun::create($attributes);
    }

    public function updateRun(SettlementGenerationRun $run, array $changes): void
    {
        $run->update($changes);
    }
}
