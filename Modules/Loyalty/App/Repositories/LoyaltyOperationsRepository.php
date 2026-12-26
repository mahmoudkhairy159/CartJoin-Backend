<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Loyalty\App\Contracts\LoyaltyOperationsRepositoryInterface;
use Modules\Loyalty\App\Models\LoyaltyAdjustmentRequest;
use Modules\Loyalty\App\Models\LoyaltyAuditEvent;
use Modules\Loyalty\App\Models\LoyaltyExport;
use Modules\Loyalty\App\Models\LoyaltyNotificationDelivery;
use Modules\Loyalty\App\Models\LoyaltyReconciliationRun;
use Modules\Loyalty\App\Models\LoyaltyRiskAlert;
use Modules\Loyalty\App\Models\LoyaltyTierHistory;
use Modules\Loyalty\App\Repositories\Concerns\PersistsLoyaltyRecords;

final class LoyaltyOperationsRepository extends CustomBaseRepository implements LoyaltyOperationsRepositoryInterface
{
    use PersistsLoyaltyRecords;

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

    public function latestReconciliation(int $tenantId): ?LoyaltyReconciliationRun
    {
        return LoyaltyReconciliationRun::where('tenant_id', $tenantId)->latest('id')->first();
    }

    public function platformReconciliation(string $publicId): LoyaltyReconciliationRun
    {
        return LoyaltyReconciliationRun::where('public_id', $publicId)->firstOrFail();
    }

    public function lockPlatformAlert(string $publicId): LoyaltyRiskAlert
    {
        return LoyaltyRiskAlert::where('public_id', $publicId)->lockForUpdate()->firstOrFail();
    }

    public function firstOrCreateDelivery(array $identity, array $defaults): LoyaltyNotificationDelivery
    {
        $delivery = LoyaltyNotificationDelivery::query()->firstOrCreate($identity, $defaults);
        if (! $delivery->exists) {
            throw new \RuntimeException('Loyalty notification was not recorded.');
        }

        return $delivery;
    }

    public function createAdjustmentRequest(array $attributes): LoyaltyAdjustmentRequest
    {
        $record = new LoyaltyAdjustmentRequest($attributes);
        $this->persist($record);

        return $record;
    }

    public function createAuditEvent(array $attributes): LoyaltyAuditEvent
    {
        $record = new LoyaltyAuditEvent($attributes);
        $this->persist($record);

        return $record;
    }

    public function createExport(array $attributes): LoyaltyExport
    {
        $record = new LoyaltyExport($attributes);
        $this->persist($record);

        return $record;
    }

    public function createReconciliationRun(array $attributes): LoyaltyReconciliationRun
    {
        $record = new LoyaltyReconciliationRun($attributes);
        $this->persist($record);

        return $record;
    }

    public function createRiskAlert(array $attributes): LoyaltyRiskAlert
    {
        $record = new LoyaltyRiskAlert($attributes);
        $this->persist($record);

        return $record;
    }

    public function createTierHistory(array $attributes): LoyaltyTierHistory
    {
        $record = new LoyaltyTierHistory($attributes);
        $this->persist($record);

        return $record;
    }

    public function updateAdjustmentRequest(LoyaltyAdjustmentRequest $record, array $values): void
    {
        $this->persist($record->fill($values));
    }

    public function updateNotificationDelivery(LoyaltyNotificationDelivery $record, array $values): void
    {
        $this->persist($record->fill($values));
    }

    public function updateReconciliationRun(LoyaltyReconciliationRun $record, array $values): void
    {
        $this->persist($record->fill($values));
    }

    public function updateRiskAlert(LoyaltyRiskAlert $record, array $values): void
    {
        $this->persist($record->fill($values));
    }
}
