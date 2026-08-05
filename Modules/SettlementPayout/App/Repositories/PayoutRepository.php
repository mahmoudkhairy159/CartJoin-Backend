<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Models\Payout;

class PayoutRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Payout::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function findScoped(int $tenantId, int $id, array $with = []): ?Payout
    {
        return Payout::where('tenant_id', $tenantId)
            ->where('id', $id)
            ->with($with)
            ->first();
    }

    public function findScopedForVendor(int $tenantId, int $vendorId, int $id, array $with = []): ?Payout
    {
        return Payout::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('id', $id)
            ->with($with)
            ->first();
    }

    public function lockScoped(int $tenantId, int $id): ?Payout
    {
        return Payout::where('tenant_id', $tenantId)
            ->where('id', $id)
            ->lockForUpdate()
            ->first();
    }

    public function findAny(int $id, array $with = []): ?Payout
    {
        return Payout::where('id', $id)
            ->with($with)
            ->first();
    }

    public function lockAny(int $id): ?Payout
    {
        return Payout::where('id', $id)
            ->lockForUpdate()
            ->first();
    }

    public function findForSettlement(int $tenantId, int $settlementId): ?Payout
    {
        return Payout::where('tenant_id', $tenantId)
            ->where('settlement_id', $settlementId)
            ->first();
    }

    public function findByIdempotencyKey(int $tenantId, string $key): ?Payout
    {
        return Payout::where('tenant_id', $tenantId)
            ->where('idempotency_key', $key)
            ->first();
    }

    /**
     * Manual-transfer reference uniqueness check (tenant + provider scope).
     * REQ-058-014: the reference shall be unique in its tenant/provider scope.
     */
    public function referenceExists(int $tenantId, string $provider, string $reference, ?int $excludeId = null): bool
    {
        $query = Payout::where('tenant_id', $tenantId)
            ->where('provider', $provider)
            ->where('transfer_reference', $reference);

        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->exists();
    }

    public function listScoped(int $tenantId, array $filters = [], int $perPage = 15, array $with = [])
    {
        return Payout::where('tenant_id', $tenantId)
            ->filter($filters)
            ->with($with)
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    public function listScopedForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15, array $with = [])
    {
        return Payout::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->filter($filters)
            ->with($with)
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    /**
     * Cross-tenant list for the admin reconciliation surface.
     */
    public function listAll(array $filters = [], int $perPage = 15, array $with = [])
    {
        return Payout::filter($filters)
            ->with($with)
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }
}
