<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Loyalty\App\Models\LoyaltyAdjustmentRequest;
use Modules\Loyalty\App\Models\LoyaltyAuditEvent;
use Modules\Loyalty\App\Models\LoyaltyExport;
use Modules\Loyalty\App\Models\LoyaltyNotificationDelivery;
use Modules\Loyalty\App\Models\LoyaltyReconciliationRun;
use Modules\Loyalty\App\Models\LoyaltyRiskAlert;
use Modules\Loyalty\App\Models\LoyaltyTierHistory;

interface LoyaltyOperationsRepositoryInterface
{
    public function adjustmentQueryForTenant(int $tenantId): Builder;

    public function findAdjustmentByPublicId(int $tenantId, string $publicId, bool $lock = false): ?object;

    public function findExportByPublicId(int $tenantId, string $publicId): ?object;

    public function riskAlertQueryForTenant(int $tenantId): Builder;

    public function tierHistoryQueryForTenant(int $tenantId): Builder;

    public function latestReconciliation(int $tenantId): ?LoyaltyReconciliationRun;

    public function platformReconciliation(string $publicId): LoyaltyReconciliationRun;

    public function lockPlatformAlert(string $publicId): LoyaltyRiskAlert;

    public function firstOrCreateDelivery(array $identity, array $defaults): LoyaltyNotificationDelivery;

    public function createAdjustmentRequest(array $attributes): LoyaltyAdjustmentRequest;

    public function createAuditEvent(array $attributes): LoyaltyAuditEvent;

    public function createExport(array $attributes): LoyaltyExport;

    public function createReconciliationRun(array $attributes): LoyaltyReconciliationRun;

    public function createRiskAlert(array $attributes): LoyaltyRiskAlert;

    public function createTierHistory(array $attributes): LoyaltyTierHistory;

    public function updateAdjustmentRequest(LoyaltyAdjustmentRequest $record, array $values): void;

    public function updateNotificationDelivery(LoyaltyNotificationDelivery $record, array $values): void;

    public function updateReconciliationRun(LoyaltyReconciliationRun $record, array $values): void;

    public function updateRiskAlert(LoyaltyRiskAlert $record, array $values): void;
}
