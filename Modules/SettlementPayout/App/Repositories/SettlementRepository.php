<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Models\Settlement;

class SettlementRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Settlement::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function findScoped(int $tenantId, int $id, array $with = []): ?Settlement
    {
        return Settlement::where('tenant_id', $tenantId)
            ->where('id', $id)
            ->with($with)
            ->first();
    }

    public function findScopedForVendor(int $tenantId, int $vendorId, int $id, array $with = []): ?Settlement
    {
        return Settlement::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('id', $id)
            ->with($with)
            ->first();
    }

    public function lockScoped(int $tenantId, int $id): ?Settlement
    {
        return Settlement::where('tenant_id', $tenantId)
            ->where('id', $id)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Detect any overlapping statement for the same tenant/vendor/currency.
     * Returns the colliding statement if one exists (exact duplicates are
     * rejected by the unique index; overlaps are rejected here).
     */
    public function findOverlap(
        int $tenantId,
        int $vendorId,
        int $currencyId,
        string $periodStart,
        string $periodEnd,
        ?int $excludeId = null,
    ): ?Settlement {
        $query = Settlement::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)
            ->where('period_start', '<', $periodEnd)
            ->where('period_end', '>', $periodStart);

        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->first();
    }

    public function findLastClosed(int $tenantId, int $vendorId, int $currencyId): ?Settlement
    {
        return Settlement::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)
            ->whereIn('status', SettlementStatus::immutable())
            ->orderByDesc('period_end')
            ->first();
    }

    public function listScoped(int $tenantId, array $filters = [], int $perPage = 15, array $with = [])
    {
        return Settlement::where('tenant_id', $tenantId)
            ->filter($filters)
            ->with($with)
            ->orderByDesc('period_end')
            ->paginate($perPage);
    }

    public function listScopedForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15, array $with = [])
    {
        return Settlement::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->filter($filters)
            ->with($with)
            ->orderByDesc('period_end')
            ->paginate($perPage);
    }

    /**
     * Cross-tenant list for the admin surface (explicit permission required).
     */
    public function listAll(array $filters = [], int $perPage = 15, array $with = [])
    {
        return Settlement::filter($filters)
            ->with($with)
            ->orderByDesc('period_end')
            ->paginate($perPage);
    }
}
