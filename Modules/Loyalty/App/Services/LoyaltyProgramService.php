<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use App\Support\ApiPagination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyProgramServiceInterface;
use Modules\Loyalty\App\Enums\LoyaltyOutstandingPointsDisposition;
use Modules\Loyalty\App\Enums\LoyaltyProgramStatus;
use Modules\Loyalty\App\Enums\LoyaltyProgramVersionStatus;
use Modules\Loyalty\App\Enums\LoyaltyTierStatus;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyProgram;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;
use Modules\Loyalty\App\Models\LoyaltyTier;
use Modules\Loyalty\App\Repositories\LoyaltyProgramRepository;

/**
 * Program/version lifecycle, tier governance, monotonic threshold enforcement.
 */
final class LoyaltyProgramService implements LoyaltyProgramServiceInterface
{
    public function __construct(
        private LoyaltyProgramRepository $programs,
        private LoyaltyAuditService $audit,
    ) {}

    public function showProgram(int $tenantId): array
    {
        $program = $this->programs->findActiveForTenant($tenantId)
            ?? $this->programs->findDefaultForTenant($tenantId)
            ?? throw LoyaltyIneligibleException::for('feature_unavailable');
        $program->load(['currentRuleVersion', 'translations']);

        return [
            'public_id' => $program->public_id,
            'code' => $program->code,
            'status' => $program->status?->key(),
            'status_id' => $program->status?->value,
            'currency_id' => $program->currency_id,
            'current_version' => $program->currentRuleVersion ? [
                'public_id' => $program->currentRuleVersion->public_id,
                'version_number' => $program->currentRuleVersion->version_number,
            ] : null,
        ];
    }

    public function upsertProgram(int $tenantId, int $actorId, array $data): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $data): array {
            $program = $this->programs->findActiveForTenant($tenantId)
                ?? $this->programs->findDefaultForTenant($tenantId);
            $payload = [
                'tenant_id' => $tenantId,
                'code' => $data['code'] ?? ($program?->code ?? 'DEFAULT'),
                'status' => $program?->status?->value ?? LoyaltyProgramStatus::ACTIVE->value,
                'currency_id' => $data['currency_id'] ?? $program?->currency_id,
                'timezone' => $data['timezone'] ?? $program?->timezone ?? 'UTC',
            ];
            if ($program === null) {
                $payload['public_id'] = (string) Str::uuid();
                $payload['is_default'] = 1;
                $program = LoyaltyProgram::query()->create($payload);
            } else {
                $before = $program->only(['code', 'status', 'currency_id', 'timezone']);
                $program->update($payload);
            }
            $this->audit->record(
                $tenantId,
                'loyalty.program.updated',
                'loyalty_program',
                $program->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
                before: $before ?? null,
                after: $program->only(['code', 'status', 'currency_id', 'timezone']),
            );

            return ['public_id' => $program->public_id];
        }, 3);
    }

    public function listVersions(int $tenantId, array $filters = [], int $perPage = 15): array
    {
        $p = $this->programs->versionQueryForTenant($tenantId)
            ->latest('version_number')->paginate(ApiPagination::limit($perPage));

        return $this->paginate(ApiPagination::limit($p));
    }

    public function showVersion(int $tenantId, string $versionPublicId): array
    {
        $version = $this->programs->findVersionByPublicId($tenantId, $versionPublicId)
            ?? throw LoyaltyIneligibleException::for('program_not_found');

        return ['public_id' => $version->public_id, 'version_number' => $version->version_number];
    }

    public function createDraftVersion(int $tenantId, int $actorId, array $rules): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $rules): array {
            $program = $this->programs->findActiveForTenant($tenantId)
                ?? $this->programs->findDefaultForTenant($tenantId)
                ?? throw LoyaltyIneligibleException::for('feature_unavailable');
            $next = ((int) $this->programs->versionQueryForTenant($tenantId)
                ->where('loyalty_program_id', $program->id)
                ->max('version_number')) + 1;
            $version = LoyaltyProgramVersion::query()->create(array_merge($rules, [
                'public_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'loyalty_program_id' => $program->id,
                'version_number' => $next,
                'status' => LoyaltyProgramVersionStatus::DRAFT->value,
                'created_by_type' => 'tenant_admin',
                'created_by_id' => $actorId,
            ]));
            $this->audit->record(
                $tenantId,
                'loyalty.program-version.created',
                'loyalty_program_version',
                $version->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
                after: ['version_number' => $version->version_number, 'status' => $version->status->value],
            );

            return ['public_id' => $version->public_id, 'version_number' => $version->version_number];
        }, 3);
    }

    public function activateVersion(int $tenantId, int $actorId, string $versionPublicId): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $versionPublicId): array {
            $version = $this->programs->findVersionByPublicId($tenantId, $versionPublicId, lock: true)
                ?? throw LoyaltyIneligibleException::for('program_not_found');
            if ($version->status === LoyaltyProgramVersionStatus::ACTIVE) {
                return ['public_id' => $version->public_id, 'status' => $version->status->key()];
            }
            if ($version->status !== LoyaltyProgramVersionStatus::DRAFT) {
                throw LoyaltyStateConflictException::for('invalid_state_transition');
            }
            $effectiveFrom = now();
            // Retire prior active versions.
            LoyaltyProgramVersion::query()
                ->where('tenant_id', $tenantId)
                ->where('loyalty_program_id', $version->loyalty_program_id)
                ->where('status', LoyaltyProgramVersionStatus::ACTIVE->value)
                ->update(['status' => LoyaltyProgramVersionStatus::RETIRED->value, 'effective_to' => $effectiveFrom]);
            $version->update([
                'status' => LoyaltyProgramVersionStatus::ACTIVE->value,
                'effective_from' => $effectiveFrom,
                'approved_by_type' => 'tenant_admin',
                'approved_by_id' => $actorId,
            ]);
            LoyaltyProgram::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($version->loyalty_program_id)
                ->update(['current_rule_version_id' => $version->id]);
            $this->audit->record(
                $tenantId,
                'loyalty.program-version.activated',
                'loyalty_program_version',
                $version->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
                after: ['status' => LoyaltyProgramVersionStatus::ACTIVE->value],
            );

            return ['public_id' => $version->public_id, 'status' => LoyaltyProgramVersionStatus::ACTIVE->key()];
        }, 3);
    }

    public function pauseProgram(int $tenantId, int $actorId): array
    {
        return $this->transitionProgram($tenantId, $actorId, LoyaltyProgramStatus::ACTIVE, LoyaltyProgramStatus::PAUSED);
    }

    public function resumeProgram(int $tenantId, int $actorId): array
    {
        return $this->transitionProgram($tenantId, $actorId, LoyaltyProgramStatus::PAUSED, LoyaltyProgramStatus::ACTIVE);
    }

    public function deactivateProgram(int $tenantId, int $actorId): array
    {
        return DB::transaction(function () use ($tenantId, $actorId): array {
            $program = $this->programs->queryForTenant($tenantId)
                ->where('is_default', 1)
                ->lockForUpdate()
                ->first()
                ?? throw LoyaltyIneligibleException::for('feature_unavailable');
            if ($program->status !== LoyaltyProgramStatus::WINDING_DOWN) {
                throw LoyaltyStateConflictException::for('invalid_state_transition');
            }
            if ($program->wind_down_ends_at?->isFuture()) {
                throw LoyaltyStateConflictException::for('invalid_state_transition');
            }
            $disposition = LoyaltyOutstandingPointsDisposition::tryFrom(
                (int) ($program->metadata['outstanding_points_disposition'] ?? 0)
            );
            if ($disposition === null) {
                throw LoyaltyStateConflictException::for('invalid_state_transition');
            }
            if ($disposition === LoyaltyOutstandingPointsDisposition::MIGRATE_TO_REPLACEMENT_PROGRAM
                && empty($program->metadata['migration_completed_at'])) {
                throw LoyaltyStateConflictException::for('invalid_state_transition');
            }
            $hasOutstandingPoints = LoyaltyAccount::query()
                ->where('tenant_id', $tenantId)
                ->where('loyalty_program_id', $program->id)
                ->where(fn ($query) => $query->where('points_balance', '!=', 0)->orWhere('reserved_points', '!=', 0))
                ->exists();
            if ($hasOutstandingPoints) {
                throw LoyaltyStateConflictException::for('invalid_state_transition');
            }

            $program->update(['status' => LoyaltyProgramStatus::INACTIVE->value]);
            $this->audit->record(
                $tenantId,
                'loyalty.program.status-changed',
                'loyalty_program',
                $program->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
                before: ['status' => LoyaltyProgramStatus::WINDING_DOWN->value],
                after: ['status' => LoyaltyProgramStatus::INACTIVE->value],
            );

            return ['public_id' => $program->public_id, 'status' => LoyaltyProgramStatus::INACTIVE->key()];
        }, 3);
    }

    public function beginWindDown(int $tenantId, int $actorId, array $data): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $data): array {
            $program = $this->programs->queryForTenant($tenantId)
                ->where('is_default', 1)
                ->lockForUpdate()
                ->first()
                ?? throw LoyaltyIneligibleException::for('feature_unavailable');
            if (! in_array($program->status, [LoyaltyProgramStatus::ACTIVE, LoyaltyProgramStatus::PAUSED], true)) {
                throw LoyaltyStateConflictException::for('invalid_state_transition');
            }

            $disposition = LoyaltyOutstandingPointsDisposition::from((int) $data['outstanding_points_disposition']);
            $replacement = null;
            if ($disposition === LoyaltyOutstandingPointsDisposition::MIGRATE_TO_REPLACEMENT_PROGRAM) {
                $replacement = $this->programs->findByPublicId($tenantId, (string) $data['replacement_program'], lock: true)
                    ?? throw LoyaltyIneligibleException::for('program_not_found');
                if ($replacement->is($program)) {
                    throw LoyaltyStateConflictException::for('invalid_state_transition');
                }
            }

            $program->update([
                'status' => LoyaltyProgramStatus::WINDING_DOWN->value,
                'wind_down_ends_at' => $data['wind_down_ends_at'] ?? null,
                'metadata' => array_merge($program->metadata ?? [], [
                    'outstanding_points_disposition' => $disposition->value,
                    'replacement_program_public_id' => $replacement?->public_id,
                    'wind_down_started_at' => now()->toIso8601String(),
                ]),
            ]);
            $this->audit->record(
                $tenantId,
                'loyalty.program.wind-down-started',
                'loyalty_program',
                $program->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
                before: ['status' => $program->getOriginal('status')],
                after: [
                    'status' => LoyaltyProgramStatus::WINDING_DOWN->value,
                    'outstanding_points_disposition' => $disposition->value,
                ],
            );

            return ['public_id' => $program->public_id, 'status' => LoyaltyProgramStatus::WINDING_DOWN->key()];
        }, 3);
    }

    public function listTiers(int $tenantId, array $filters = [], int $perPage = 15): array
    {
        $p = $this->programs->tierQueryForTenant($tenantId)
            ->orderBy('sort_order')->paginate(ApiPagination::limit($perPage));

        return $this->paginate(ApiPagination::limit($p));
    }

    public function showTier(int $tenantId, string $tierPublicId): array
    {
        $tier = $this->programs->findTierByPublicId($tenantId, $tierPublicId)
            ?? throw LoyaltyIneligibleException::for('program_not_found');
        $tier->load('translations');

        return [
            'public_id' => $tier->public_id,
            'code' => $tier->code,
            'qualification_metric' => $tier->qualification_metric?->key(),
            'threshold_value' => $tier->threshold_value,
            'evaluation_window_days' => $tier->evaluation_window_days,
            'grace_period_days' => $tier->grace_period_days,
            'earn_multiplier_numerator' => $tier->earn_multiplier_numerator,
            'earn_multiplier_denominator' => $tier->earn_multiplier_denominator,
            'benefit_codes' => $tier->benefit_codes ?? [],
            'effective_from' => $tier->effective_from?->toIso8601String(),
            'effective_to' => $tier->effective_to?->toIso8601String(),
            'translations' => $tier->translations->map(fn ($translation): array => [
                'locale' => $translation->locale,
                'name' => $translation->name,
                'description' => $translation->description,
            ])->values()->all(),
        ];
    }

    public function createTier(int $tenantId, int $actorId, array $data): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $data): array {
            $program = $this->programs->findActiveForTenant($tenantId)
                ?? $this->programs->findDefaultForTenant($tenantId)
                ?? throw LoyaltyIneligibleException::for('feature_unavailable');
            $tier = LoyaltyTier::query()->create([
                'tenant_id' => $tenantId,
                'public_id' => (string) Str::uuid(),
                'loyalty_program_id' => $program->id,
                'code' => $data['code'],
                'qualification_metric' => $data['qualification_metric'] ?? 1,
                'threshold_value' => $data['threshold_value'] ?? 0,
                'evaluation_window_days' => $data['evaluation_window_days'] ?? 365,
                'grace_period_days' => $data['grace_period_days'] ?? 0,
                'earn_multiplier_numerator' => $data['earn_multiplier_numerator'] ?? 1,
                'earn_multiplier_denominator' => $data['earn_multiplier_denominator'] ?? 1,
                'benefit_codes' => $data['benefit_codes'] ?? [],
                'sort_order' => $data['sort_order'] ?? 1,
                'status' => LoyaltyTierStatus::ACTIVE->value,
                'effective_from' => $data['effective_from'] ?? now(),
                'effective_to' => $data['effective_to'] ?? null,
            ]);
            foreach ($data['translations'] as $translation) {
                $tier->translations()->create($translation + ['tenant_id' => $tenantId]);
            }
            $this->assertMonotonicThresholds($tenantId, $program->id);
            $this->audit->record(
                $tenantId,
                'loyalty.tier.created',
                'loyalty_tier',
                $tier->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
                after: ['code' => $tier->code, 'threshold_value' => $tier->threshold_value],
            );

            return ['public_id' => $tier->public_id];
        }, 3);
    }

    public function updateTier(int $tenantId, int $actorId, string $tierPublicId, array $data): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $tierPublicId, $data): array {
            $tier = $this->programs->findTierByPublicId($tenantId, $tierPublicId, lock: true)
                ?? throw LoyaltyIneligibleException::for('program_not_found');
            $before = $tier->only([
                'code', 'qualification_metric', 'threshold_value', 'evaluation_window_days',
                'grace_period_days', 'earn_multiplier_numerator', 'earn_multiplier_denominator',
                'benefit_codes', 'sort_order', 'effective_from', 'effective_to',
            ]);
            $translations = $data['translations'] ?? null;
            unset($data['translations']);
            $tier->update($data);
            if ($translations !== null) {
                foreach ($translations as $translation) {
                    $tier->translations()->updateOrCreate(
                        ['locale' => $translation['locale']],
                        $translation + ['tenant_id' => $tenantId],
                    );
                }
            }
            $this->assertMonotonicThresholds($tenantId, $tier->loyalty_program_id);
            $this->audit->record(
                $tenantId,
                'loyalty.tier.updated',
                'loyalty_tier',
                $tier->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
                before: $before,
                after: $tier->fresh()->only(array_keys($before)),
            );

            return ['public_id' => $tier->public_id];
        }, 3);
    }

    public function deactivateTier(int $tenantId, int $actorId, string $tierPublicId): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $tierPublicId): array {
            $tier = $this->programs->findTierByPublicId($tenantId, $tierPublicId, lock: true)
                ?? throw LoyaltyIneligibleException::for('program_not_found');
            $before = ['status' => $tier->status->value];
            $tier->update(['status' => LoyaltyTierStatus::INACTIVE->value]);
            $this->audit->record(
                $tenantId,
                'loyalty.tier.deactivated',
                'loyalty_tier',
                $tier->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
                before: $before,
                after: ['status' => LoyaltyTierStatus::INACTIVE->value],
            );

            return ['public_id' => $tier->public_id, 'status' => LoyaltyTierStatus::INACTIVE->key()];
        }, 3);
    }

    private function transitionProgram(
        int $tenantId,
        int $actorId,
        LoyaltyProgramStatus $expected,
        LoyaltyProgramStatus $to,
    ): array {
        return DB::transaction(function () use ($tenantId, $actorId, $expected, $to): array {
            $program = $this->programs->queryForTenant($tenantId)
                ->where('is_default', 1)
                ->lockForUpdate()
                ->first()
                ?? throw LoyaltyIneligibleException::for('feature_unavailable');
            if ($program->status !== $expected) {
                throw LoyaltyStateConflictException::for('invalid_state_transition');
            }
            $program->update(['status' => $to->value]);
            $this->audit->record(
                $tenantId,
                'loyalty.program.status-changed',
                'loyalty_program',
                $program->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
                before: ['status' => $expected->value],
                after: ['status' => $to->value],
            );

            return ['public_id' => $program->public_id, 'status' => $to->key()];
        }, 3);
    }

    private function assertMonotonicThresholds(int $tenantId, int $programId): void
    {
        $tiers = $this->programs->tierQueryForTenant($tenantId)
            ->where('loyalty_program_id', $programId)
            ->where('status', LoyaltyTierStatus::ACTIVE->value)
            ->orderBy('threshold_value')->get(['threshold_value']);
        $prev = -1;
        foreach ($tiers as $tier) {
            if ($tier->threshold_value <= $prev) {
                throw new LoyaltyStateConflictException(trans('loyalty::app.tier_overlap'));
            }
            $prev = $tier->threshold_value;
        }
    }

    private function paginate($paginator): array
    {
        return [
            'items' => $paginator->items(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ];
    }
}
