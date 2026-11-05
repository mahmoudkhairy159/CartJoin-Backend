<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\SettlementPayout\App\Contracts\SettlementSettingServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\SettlementCadence;
use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;
use Modules\SettlementPayout\App\Repositories\TenantVendorSettlementSettingRepository;
use Modules\SettlementPayout\App\Support\SettlementMath;

/**
 * Per-relationship schedule management and due-period resolution
 * (US1 / REQ-058-001..002). Tenant identity is always resolved from context.
 */
class SettlementSettingService implements SettlementSettingServiceInterface
{
    public function __construct(
        private readonly TenantVendorSettlementSettingRepository $settings,
        private readonly SettlementPeriodResolver $resolver,
    ) {}

    public function get(int $tenantId, int $vendorId, array $with = []): ?TenantVendorSettlementSetting
    {
        return $this->settings->findForRelationship($tenantId, $vendorId, $with);
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15, array $with = [])
    {
        return $this->settings->listForTenant($tenantId, $filters, $perPage, $with);
    }

    public function upsert(int $tenantId, int $vendorId, array $data): TenantVendorSettlementSetting
    {
        $this->assertApprovedRelationship($tenantId, $vendorId);

        $cadence = SettlementCadence::from((int) ($data['cadence'] ?? SettlementCadence::WEEKLY->value));
        $timezone = (string) ($data['timezone'] ?? 'UTC');
        $closingDay = isset($data['closing_day']) ? (int) $data['closing_day'] : null;

        $this->resolver->assertValidTimezone($timezone);
        $this->resolver->assertValidClosingDay($cadence, $closingDay);

        $minimum = isset($data['minimum_payout_amount'])
            ? SettlementMath::normalizeScale($data['minimum_payout_amount'])
            : '0.00';
        if (SettlementMath::isNegative($minimum)) {
            throw new \InvalidArgumentException(
                __('settlementpayout::app.errors.negative-minimum')
            );
        }

        $delay = isset($data['payout_delay_days']) ? (int) $data['payout_delay_days'] : 0;
        if ($delay < 0) {
            throw new \InvalidArgumentException(
                __('settlementpayout::app.errors.negative-delay')
            );
        }

        $currencyId = (int) $data['currency_id'];

        return DB::transaction(function () use (
            $tenantId, $vendorId, $cadence, $timezone, $closingDay, $minimum, $delay, $currencyId, $data
        ): TenantVendorSettlementSetting {
            $existing = $this->settings->lockForRelationship($tenantId, $vendorId);

            $attributes = [
                'tenant_id' => $tenantId,
                'vendor_id' => $vendorId,
                'currency_id' => $currencyId,
                'cadence' => $cadence->value,
                'timezone' => $timezone,
                'closing_day' => $closingDay,
                'payout_delay_days' => $delay,
                'minimum_payout_amount' => $minimum,
                'is_enabled' => (int) ($data['is_enabled'] ?? 1),
            ];

            if ($existing instanceof TenantVendorSettlementSetting) {
                $existing->update($attributes);

                return $existing->fresh();
            }

            $created = new TenantVendorSettlementSetting($attributes);
            $created->save();

            return $created->fresh();
        });
    }

    public function resolveDuePeriod(int $tenantId, int $vendorId): ?SettlementPeriod
    {
        $setting = $this->settings->findForRelationship($tenantId, $vendorId);
        if ($setting === null || $setting->is_enabled !== 1) {
            return null;
        }

        return $this->resolver->duePeriod($setting);
    }

    public function resolvePeriodForWindow(int $tenantId, int $vendorId, string $from, string $to): SettlementPeriod
    {
        $setting = $this->settings->findForRelationship($tenantId, $vendorId);
        $timezone = $setting?->timezone ?? 'UTC';

        return $this->resolver->window($timezone, $from, $to);
    }

    /**
     * Require an approved tenant_vendors link (status = APPROVED = 2).
     * Soft cross-module check — no Vendor model coupling.
     *
     * @throws \InvalidArgumentException
     */
    private function assertApprovedRelationship(int $tenantId, int $vendorId): void
    {
        $approved = DB::table('tenant_vendors')
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('status', 2) // APPROVED
            ->exists();

        if (! $approved) {
            throw new \InvalidArgumentException(
                __('settlementpayout::app.errors.unapproved-relationship')
            );
        }
    }
}
