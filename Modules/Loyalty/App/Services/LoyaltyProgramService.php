<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyProgramRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyProgramServiceInterface;
use Modules\Loyalty\App\Enums\LoyaltyProgramStatus;
use Modules\Loyalty\App\Enums\LoyaltyProgramVersionStatus;
use Modules\Loyalty\App\Enums\LoyaltyTierStatus;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;

/**
 * Program/version lifecycle, tier governance, monotonic threshold enforcement.
 */
final class LoyaltyProgramService implements LoyaltyProgramServiceInterface
{
    public function __construct(
        private LoyaltyProgramRepositoryInterface $programs,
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
                'status' => $data['status'] ?? LoyaltyProgramStatus::ACTIVE->value,
                'currency_id' => $data['currency_id'] ?? null,
                'timezone' => $data['timezone'] ?? 'UTC',
            ];
            if ($program === null) {
                $payload['public_id'] = (string) Str::uuid();
                $payload['is_default'] = 1;
                $program = \Modules\Loyalty\App\Models\LoyaltyProgram::query()->create($payload);
            } else {
                $program->update($payload);
            }

            return ['public_id' => $program->public_id];
        }, 3);
    }

    public function listVersions(int $tenantId, array $filters = [], int $perPage = 15): array
    {
        $p = $this->programs->versionQueryForTenant($tenantId)
            ->latest('version_number')->paginate($perPage);

        return $this->paginate($p);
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

            return ['public_id' => $version->public_id, 'version_number' => $version->version_number];
        }, 3);
    }

    public function activateVersion(int $tenantId, int $actorId, string $versionPublicId): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $versionPublicId): array {
            $version = $this->programs->findVersionByPublicId($tenantId, $versionPublicId, lock: true)
                ?? throw LoyaltyIneligibleException::for('program_not_found');
            // Retire prior active versions.
            LoyaltyProgramVersion::query()
                ->where('tenant_id', $tenantId)
                ->where('loyalty_program_id', $version->loyalty_program_id)
                ->where('status', LoyaltyProgramVersionStatus::ACTIVE->value)
                ->update(['status' => LoyaltyProgramVersionStatus::RETIRED->value, 'effective_to' => now()]);
            $version->update([
                'status' => LoyaltyProgramVersionStatus::ACTIVE->value,
                'effective_from' => $version->effective_from ?? now(),
                'approved_by_type' => 'tenant_admin',
                'approved_by_id' => $actorId,
            ]);
            \Modules\Loyalty\App\Models\LoyaltyProgram::query()
                ->whereKey($version->loyalty_program_id)
                ->update(['current_rule_version_id' => $version->id]);

            return ['public_id' => $version->public_id, 'status' => LoyaltyProgramVersionStatus::ACTIVE->key()];
        }, 3);
    }

    public function pauseProgram(int $tenantId, int $actorId): array
    {
        return $this->transitionProgram($tenantId, LoyaltyProgramStatus::ACTIVE, LoyaltyProgramStatus::PAUSED);
    }

    public function resumeProgram(int $tenantId, int $actorId): array
    {
        return $this->transitionProgram($tenantId, LoyaltyProgramStatus::PAUSED, LoyaltyProgramStatus::ACTIVE);
    }

    public function deactivateProgram(int $tenantId, int $actorId): array
    {
        return $this->transitionProgram($tenantId, LoyaltyProgramStatus::WINDING_DOWN, LoyaltyProgramStatus::INACTIVE);
    }

    public function listTiers(int $tenantId, array $filters = [], int $perPage = 15): array
    {
        $p = $this->programs->tierQueryForTenant($tenantId)
            ->orderBy('sort_order')->paginate($perPage);

        return $this->paginate($p);
    }

    public function showTier(int $tenantId, string $tierPublicId): array
    {
        $tier = $this->programs->findTierByPublicId($tenantId, $tierPublicId)
            ?? throw LoyaltyIneligibleException::for('program_not_found');

        return [
            'public_id' => $tier->public_id,
            'code' => $tier->code,
            'qualification_metric' => $tier->qualification_metric?->key(),
            'threshold_value' => $tier->threshold_value,
        ];
    }

    public function createTier(int $tenantId, int $actorId, array $data): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $data): array {
            $program = $this->programs->findActiveForTenant($tenantId)
                ?? $this->programs->findDefaultForTenant($tenantId)
                ?? throw LoyaltyIneligibleException::for('feature_unavailable');
            $tier = \Modules\Loyalty\App\Models\LoyaltyTier::query()->create([
                'tenant_id' => $tenantId,
                'public_id' => (string) Str::uuid(),
                'loyalty_program_id' => $program->id,
                'code' => $data['code'],
                'qualification_metric' => $data['qualification_metric'] ?? 1,
                'threshold_value' => $data['threshold_value'] ?? 0,
                'earn_multiplier_numerator' => $data['earn_multiplier_numerator'] ?? 1,
                'earn_multiplier_denominator' => $data['earn_multiplier_denominator'] ?? 1,
                'sort_order' => $data['sort_order'] ?? 1,
                'status' => LoyaltyTierStatus::ACTIVE->value,
            ]);
            $this->assertMonotonicThresholds($tenantId, $program->id);

            return ['public_id' => $tier->public_id];
        }, 3);
    }

    public function updateTier(int $tenantId, int $actorId, string $tierPublicId, array $data): array
    {
        return DB::transaction(function () use ($tenantId, $tierPublicId, $data): array {
            $tier = $this->programs->findTierByPublicId($tenantId, $tierPublicId, lock: true)
                ?? throw LoyaltyIneligibleException::for('program_not_found');
            $tier->update($data);
            $this->assertMonotonicThresholds($tenantId, $tier->loyalty_program_id);

            return ['public_id' => $tier->public_id];
        }, 3);
    }

    public function deactivateTier(int $tenantId, int $actorId, string $tierPublicId): array
    {
        $tier = $this->programs->findTierByPublicId($tenantId, $tierPublicId, lock: true)
            ?? throw LoyaltyIneligibleException::for('program_not_found');
        $tier->update(['status' => LoyaltyTierStatus::INACTIVE->value]);

        return ['public_id' => $tier->public_id, 'status' => LoyaltyTierStatus::INACTIVE->key()];
    }

    private function transitionProgram(int $tenantId, LoyaltyProgramStatus $expected, LoyaltyProgramStatus $to): array
    {
        $program = $this->programs->findActiveForTenant($tenantId)
            ?? $this->programs->findDefaultForTenant($tenantId)
            ?? throw LoyaltyIneligibleException::for('feature_unavailable');
        if ($program->status !== $expected) {
            throw LoyaltyStateConflictException::for('invalid_state_transition');
        }
        $program->update(['status' => $to->value]);

        return ['public_id' => $program->public_id, 'status' => $to->key()];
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
