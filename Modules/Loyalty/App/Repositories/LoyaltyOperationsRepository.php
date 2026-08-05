<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Loyalty\App\Contracts\LoyaltyOperationsRepositoryInterface;
use Modules\Loyalty\App\Models\LoyaltyAdjustmentRequest;
use Modules\Loyalty\App\Models\LoyaltyAuditEvent;
use Modules\Loyalty\App\Models\LoyaltyExport;
use Modules\Loyalty\App\Models\LoyaltyRiskAlert;
use Modules\Loyalty\App\Models\LoyaltyTierHistory;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

final class LoyaltyOperationsRepository extends CustomBaseRepository implements LoyaltyOperationsRepositoryInterface
{
    public function model(): string
    {
        return LoyaltyAdjustmentRequest::class;
    }

    public function adjustmentQueryForTenant(int $tenantId): Builder
    {
        return LoyaltyAdjustmentRequest::query()->where('tenant_id', $tenantId);
    }

    public function findAdjustmentByPublicId(int $tenantId, string $publicId, bool $lock = false): ?object
    {
        $query = $this->adjustmentQueryForTenant($tenantId)->where('public_id', $publicId);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    public function findAdjustmentByIdempotencyKey(int $tenantId, string $key): ?object
    {
        return $this->adjustmentQueryForTenant($tenantId)->where('idempotency_key', $key)->first();
    }

    public function exportQueryForTenant(int $tenantId): Builder
    {
        return LoyaltyExport::query()->where('tenant_id', $tenantId);
    }

    public function findExportByPublicId(int $tenantId, string $publicId): ?object
    {
        return $this->exportQueryForTenant($tenantId)->where('public_id', $publicId)->first();
    }

    public function riskAlertQueryForTenant(int $tenantId): Builder
    {
        return LoyaltyRiskAlert::query()->where('tenant_id', $tenantId);
    }

    public function findRiskAlertByPublicId(int $tenantId, string $publicId, bool $lock = false): ?object
    {
        $query = $this->riskAlertQueryForTenant($tenantId)->where('public_id', $publicId);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    public function auditQueryForTenant(int $tenantId): Builder
    {
        return LoyaltyAuditEvent::query()->where('tenant_id', $tenantId);
    }

    public function tierHistoryQueryForTenant(int $tenantId): Builder
    {
        return LoyaltyTierHistory::query()->where('tenant_id', $tenantId);
    }
}
