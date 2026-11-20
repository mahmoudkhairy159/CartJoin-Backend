<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementSettingServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\SettlementCadence;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Exceptions\SettlementPayoutException;
use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;
use Modules\SettlementPayout\App\Repositories\SettlementCurrencyRepository;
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
        private readonly SettlementRepositoryInterface $settlements,
        private readonly SettlementGenerationServiceInterface $generation,
        private readonly SettlementCurrencyRepository $currencies,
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
        $cadence = SettlementCadence::from((int) ($data['cadence'] ?? SettlementCadence::WEEKLY->value));
        $timezone = (string) ($data['timezone'] ?? 'UTC');
        $closingDay = $cadence !== SettlementCadence::MANUAL && isset($data['closing_day']) ? (int) $data['closing_day'] : null;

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
            $this->settlements->lockTenant($tenantId);
            abort_unless($this->hasApprovedRelationship($tenantId, $vendorId), 404);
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
                if ((int) $existing->currency_id !== $currencyId) {
                    $this->currencies->retire($existing);
                    $existing->schedule_closed_through = null;
                }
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

    public function advanceDueSchedule(int $tenantId, int $vendorId, CarbonImmutable $cutoff): bool
    {
        return DB::transaction(function () use ($tenantId, $vendorId, $cutoff): bool {
            $this->settlements->lockTenant($tenantId);
            $setting = $this->settings->lockForRelationship($tenantId, $vendorId);
            if ($setting === null || $setting->is_enabled !== 1 || $setting->closing_day === null
                || $setting->cadence === SettlementCadence::MANUAL || ! $this->hasApprovedRelationship($tenantId, $vendorId)) {
                return false;
            }
            $this->resolver->assertValidClosingDay($setting->cadence, $setting->closing_day);

            $startedAt = $setting->created_at?->toImmutable() ?? $setting->updated_at?->toImmutable();
            $start = $setting->schedule_closed_through ?? ($startedAt === null
                ? CarbonImmutable::parse($this->resolver->duePeriod($setting, $cutoff)->start, 'UTC')
                : $this->resolver->boundaryAtOrBefore($setting, $startedAt)->utc());
            $end = $this->resolver->nextBoundary($setting, $start);
            if ($end->gt($cutoff)) {
                return false;
            }

            $overlap = $this->settlements->findOverlap($tenantId, $vendorId, (int) $setting->currency_id,
                $start->toIso8601String(), $end->toIso8601String());
            if ($overlap !== null && $overlap->period_start->lte($start)) {
                if ($overlap->closed_at === null || $overlap->period_end->gt($cutoff) || ! in_array($overlap->status->value,
                    [...SettlementStatus::immutable(), SettlementStatus::DISPUTED->value], true)) {
                    Log::warning('Settlement schedule is blocked by an unclosed overlapping statement', [
                        'tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'settlement_id' => $overlap->id,
                    ]);

                    return false;
                }
                $end = $overlap->period_end->toImmutable()->utc();
            } else {
                // Generate only the uncovered prefix when a manual close split this window.
                if ($overlap !== null) {
                    $end = $overlap->period_start->toImmutable()->utc();
                }

                try {
                    $this->generation->generate(new SettlementGenerationData($tenantId, $vendorId,
                        (int) $setting->currency_id, $this->resolver->window($setting->timezone,
                            $start->toIso8601String(), $end->toIso8601String()), scheduled: true));
                } catch (SettlementPayoutException $exception) {
                    // Generation rolls back its own writes; any finance hold it records remains durable.
                    Log::warning('Settlement schedule is blocked', [
                        'tenant_id' => $tenantId, 'vendor_id' => $vendorId,
                        'period_start' => $start->toIso8601String(), 'period_end' => $end->toIso8601String(),
                        'error' => $exception->errorCode(),
                    ]);

                    return false;
                }
            }

            $setting->schedule_closed_through = $end;
            TenantVendorSettlementSetting::withoutTimestamps(fn () => $setting->save());

            return true;
        }, 3);
    }

    public function resolvePeriodForWindow(int $tenantId, int $vendorId, string $from, string $to, ?int $currencyId = null): SettlementPeriod
    {
        $setting = $this->settings->findForRelationship($tenantId, $vendorId);
        $retired = $setting !== null && $currencyId !== null && $currencyId !== (int) $setting->currency_id
            ? $this->currencies->windDownTerms($setting, $currencyId) : null;
        $timezone = $retired['timezone'] ?? $setting?->timezone ?? 'UTC';

        return $this->resolver->window($timezone, $from, $to);
    }

    private function hasApprovedRelationship(int $tenantId, int $vendorId): bool
    {
        return DB::table('tenant_vendors')
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('status', 2) // APPROVED
            ->exists();
    }
}
