<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface LoyaltyOperationsRepositoryInterface
{
    public function adjustmentQueryForTenant(int $tenantId): Builder;

    public function findAdjustmentByPublicId(int $tenantId, string $publicId, bool $lock = false): ?object;

    public function findAdjustmentByIdempotencyKey(int $tenantId, string $key): ?object;

    public function exportQueryForTenant(int $tenantId): Builder;

    public function findExportByPublicId(int $tenantId, string $publicId): ?object;

    public function riskAlertQueryForTenant(int $tenantId): Builder;

    public function findRiskAlertByPublicId(int $tenantId, string $publicId, bool $lock = false): ?object;

    public function auditQueryForTenant(int $tenantId): Builder;

    public function tierHistoryQueryForTenant(int $tenantId): Builder;
}
