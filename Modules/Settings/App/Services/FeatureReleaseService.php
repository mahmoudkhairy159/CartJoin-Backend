<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Settings\App\Contracts\FeatureReleaseRepositoryInterface;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\Settings\App\Contracts\SettingRevisionRepositoryInterface;
use Modules\Settings\App\Exceptions\FeatureUnavailableException;
use Modules\Settings\App\Models\FeatureRelease;
use Modules\Settings\App\Models\SettingRevisionHead;
use Modules\Settings\App\Support\FlashSaleRelease;
use Modules\Settings\App\Support\ReleaseGateRegistry;
use Throwable;

final readonly class FeatureReleaseService implements FeatureReleaseServiceInterface
{
    public const REVISION_GROUP = 'feature-release:'.FlashSaleRelease::KEY;

    private const APPROVAL_PERCENTAGE = 50;

    private const APPROVAL_NAMED_PILOTS = 10;

    public function __construct(
        private FeatureReleaseRepositoryInterface $repository,
        private SettingRevisions $revisions,
        private SettingRevisionRepositoryInterface $history,
        private TenantContextInterface $tenantContext,
    ) {}

    public function allows(?int $tenantId): bool
    {
        return $this->allowsGate(FlashSaleRelease::KEY, $tenantId);
    }

    public function allowsGate(string $gate, ?int $tenantId): bool
    {
        $key = ReleaseGateRegistry::releaseFor($gate);
        if ($key === null || $this->deploymentOverride($key) === 'off') {
            return false;
        }

        try {
            if (! $this->validTenant($tenantId)) {
                return false;
            }

            $row = $this->repository->runtimePolicy($key, $tenantId, lock: DB::transactionLevel() > 0);
            if ($row === null) {
                return false;
            }

            $decision = (int) $row->getAttribute('audience_decision');
            $policy = $this->attributes($row) + [
                'tenant_ids' => $decision === 1 ? [$tenantId] : [],
                'excluded_tenant_ids' => $decision === 2 ? [$tenantId] : [],
            ];

            return $this->evaluate($key, $policy, $tenantId)['available'];
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    public function assertAvailable(int $tenantId): void
    {
        if (! $this->allowsGate('tenant.flash-sales.publish', $tenantId)) {
            throw new FeatureUnavailableException('tenant.flash-sales.create', 'release_unavailable');
        }
    }

    public static function revisionGroup(string $key): string
    {
        return 'feature-release:'.$key;
    }

    public function detail(string $key = FlashSaleRelease::KEY): array
    {
        $gates = ReleaseGateRegistry::gates($key);
        abort_if($gates === [], 404);
        $row = $this->repository->policy($key);
        $policy = $row === null ? [
            'tenant_ids' => [], 'excluded_tenant_ids' => [], 'enabled' => false, 'percentage' => 0,
            'owner' => null, 'expires_at' => null, 'completed' => false,
        ] : $this->snapshot($row);
        $rollout = $row === null ? null : $this->repository->latestRollout($row);
        unset($policy['managed']);

        return $policy + [
            'key' => $key,
            'label' => __('settings::feature_releases.'.str_replace('.', '-', $key).'.label'),
            'description' => __('settings::feature_releases.'.str_replace('.', '-', $key).'.description'),
            'gate_keys' => $gates,
            'expired' => $this->expired($policy),
            'source' => $row === null ? 'policy_unavailable' : ($row->managed ? 'database' : 'legacy_snapshot'),
            'policy_available' => $row !== null,
            'deployment_override' => $this->deploymentOverride($key),
            'quarantined_tenant_ids' => $row->quarantined_tenant_ids ?? [],
            'revision' => $this->revisions->current(self::revisionGroup($key), null),
            'approval_required' => $rollout?->approval_required ?? false,
            'rollout' => $rollout === null ? null : [
                'id' => $rollout->id,
                'status' => $rollout->status->key(),
                'approval_required' => $rollout->approval_required,
                'requested_by' => $rollout->requested_by,
                'approved_by' => $rollout->approved_by,
                'reason' => $rollout->reason,
                'next_stage_at' => $rollout->next_stage_at?->toIso8601String(),
                'completed_at' => $rollout->completed_at?->toIso8601String(),
                'last_error' => $rollout->last_error,
                'attempts' => $rollout->attempts,
                'stages' => $rollout->stages()->useWritePdo()->get()->map(fn ($stage) => [
                    'id' => $stage->id, 'position' => $stage->position,
                    'scheduled_at' => $stage->scheduled_at->toIso8601String(),
                    'applied_at' => $stage->applied_at?->toIso8601String(),
                    'policy' => $stage->policy,
                ])->all(),
            ],
        ];
    }

    public function preview(int $tenantId, ?array $candidate = null, string $key = FlashSaleRelease::KEY): array
    {
        $saved = $this->snapshot($this->requirePolicy($key));
        $policy = $candidate === null ? $saved : $this->normalize($candidate);
        $resolvedTenant = $this->validTenant($tenantId) ? $tenantId : null;

        return [
            'tenant_id' => $tenantId,
            'configured' => $this->evaluate($key, $policy, $resolvedTenant),
            'effective' => $this->evaluate($key, $policy, $resolvedTenant, $this->deploymentOverride($key)),
            'approval_required' => $candidate !== null && $this->requiresApproval($saved, $policy),
        ];
    }

    public function history(string $key): array
    {
        $row = $this->requirePolicy($key);
        $entries = $this->revisions->history(self::revisionGroup($key), null);
        $snapshots = $this->repository->snapshots($row, array_column($entries, 'revision'));

        foreach ($entries as &$entry) {
            $snapshot = $snapshots[$entry['revision']] ?? null;
            $entry['restorable'] = $snapshot !== null && $snapshot->before_policy !== $snapshot->after_policy;
            $entry['before_policy'] = $snapshot === null ? null : json_decode($snapshot->before_policy, true, flags: JSON_THROW_ON_ERROR);
            $entry['after_policy'] = $snapshot === null ? null : json_decode($snapshot->after_policy, true, flags: JSON_THROW_ON_ERROR);
        }
        unset($entry);

        return $entries;
    }

    public function rollbackPreview(string $key, int $entry): array
    {
        $release = $this->requirePolicy($key);
        $current = $this->snapshot($release);
        $historical = $this->beforeEntry($release, $entry);
        $audienceErrors = [];
        try {
            $this->validateAudience($historical);
        } catch (ValidationException $exception) {
            $audienceErrors = $exception->errors();
        }

        return [
            'entry_id' => $entry,
            'current_policy' => $current,
            'historical_policy' => $historical,
            'changes' => $this->changes($current, $historical),
            'expired' => $this->expired($historical),
            'approval_required' => $this->requiresApproval($current, $historical),
            'audience_valid' => $audienceErrors === [],
            'audience_errors' => $audienceErrors,
            'deployment_override' => $this->deploymentOverride($key),
            'revision' => $this->revisions->current(self::revisionGroup($key), null),
        ];
    }

    public function beforeEntry(FeatureRelease $row, int $entry): array
    {
        $head = $this->history->head(self::revisionGroup($row->key), null) ?? abort(404);
        $activity = $this->history->history($head)->useWritePdo()->whereKey($entry)->firstOrFail();
        $revision = (int) $activity->properties->get('revision');
        $snapshot = $this->repository->snapshots($row, [$revision])[$revision] ?? null;
        abort_if($snapshot === null || $snapshot->before_policy === $snapshot->after_policy, 422, 'No exact rollback snapshot is available for this entry.');

        return json_decode($snapshot->before_policy, true, flags: JSON_THROW_ON_ERROR);
    }

    public function requirePolicy(string $key): FeatureRelease
    {
        $policy = $this->repository->policy($key);
        if ($policy === null) {
            throw new HttpResponseException(response()->json([
                'message' => __('settings::feature_releases.policy-unavailable'),
                'success' => false, 'statusCode' => 409,
                'errors' => ['code' => 'policy_unavailable', 'release_key' => $key],
            ], 409));
        }

        return $policy;
    }

    public function snapshot(FeatureRelease $row): array
    {
        return $this->repository->audience($row) + $this->attributes($row);
    }

    private function attributes(FeatureRelease $row): array
    {
        return [
            'enabled' => $row->enabled,
            'percentage' => $row->percentage,
            'owner' => $row->owner,
            'expires_at' => $row->expires_at?->utc()->toIso8601String(),
            'managed' => $row->managed,
            'completed' => $row->completed,
        ];
    }

    public function normalize(array $values): array
    {
        $policy = [
            'tenant_ids' => FlashSaleRelease::sortedTenantIds($values['tenant_ids']),
            'excluded_tenant_ids' => FlashSaleRelease::sortedTenantIds($values['excluded_tenant_ids'] ?? []),
            'enabled' => (bool) $values['enabled'],
            'percentage' => (int) $values['percentage'],
            'owner' => isset($values['owner']) ? trim($values['owner']) : null,
            'expires_at' => isset($values['expires_at']) ? Date::parse($values['expires_at'])->utc()->toIso8601String() : null,
            'managed' => true,
            'completed' => false,
        ];
        if ($policy['enabled'] && (($policy['owner'] ?? '') === '' || $policy['expires_at'] === null)) {
            throw ValidationException::withMessages(['expires_at' => __('settings::feature_releases.owner-expiry')]);
        }
        $this->validateAudience($policy);

        return $policy;
    }

    public function validateAudience(array $policy): void
    {
        if (array_intersect($policy['tenant_ids'], $policy['excluded_tenant_ids']) !== []) {
            throw ValidationException::withMessages(['excluded_tenant_ids' => __('settings::feature_releases.conflicting-tenant')]);
        }
        $included = $policy['tenant_ids'];
        if ($included !== [] && array_diff($included, $this->repository->existingTenantIds($included, activeOnly: true)) !== []) {
            throw ValidationException::withMessages(['tenant_ids' => __('settings::feature_releases.inactive-pilot')]);
        }
        $excluded = $policy['excluded_tenant_ids'];
        if ($excluded !== [] && array_diff($excluded, $this->repository->existingTenantIds($excluded)) !== []) {
            throw ValidationException::withMessages(['excluded_tenant_ids' => __('settings::feature_releases.unknown-tenant')]);
        }
    }

    public function commit(FeatureRelease $row, SettingRevisionHead $head, array $before, array $after, string $reason, ?array $activity = null): void
    {
        $changes = $this->changes($before, $after);
        if ($changes !== []) {
            $this->repository->savePolicy($row, $before, $after);
        }
        if ($activity !== null) {
            $changes['rollout'] = ['old' => $activity['from'], 'new' => $activity['to']];
        }
        if ($changes === []) {
            return;
        }
        $this->revisions->record($head, $changes, reason: $reason);
        $this->repository->saveSnapshot($row, $head->revision, $before, $after);
    }

    private function changes(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $field => $value) {
            if ($before[$field] !== $value) {
                $changes[$field] = ['old' => $before[$field], 'new' => $value];
            }
        }

        return $changes;
    }

    public function requiresApproval(array $before, array $after): bool
    {
        if (! $after['enabled'] || $this->expired($after)) {
            return false;
        }
        if ($after['completed'] && ! $before['completed']) {
            return true;
        }
        $newPilots = array_diff($after['tenant_ids'], $before['enabled'] && ! $this->expired($before) ? $before['tenant_ids'] : []);
        if (count($newPilots) >= self::APPROVAL_NAMED_PILOTS
            || (count($after['tenant_ids']) >= self::APPROVAL_NAMED_PILOTS && $newPilots !== [])) {
            return true;
        }
        if ($after['percentage'] < self::APPROVAL_PERCENTAGE) {
            return false;
        }

        $expiryExtended = $before['expires_at'] !== null && ($after['expires_at'] === null
            || Date::parse($after['expires_at'])->gt(Date::parse($before['expires_at'])));

        return ! $before['enabled'] || $this->expired($before)
            || $after['percentage'] > $before['percentage']
            || $expiryExtended || $newPilots !== []
            || array_diff($before['excluded_tenant_ids'], $after['excluded_tenant_ids']) !== [];
    }

    public function expired(array $policy): bool
    {
        return $policy['expires_at'] !== null && Date::parse($policy['expires_at'])->lte(now());
    }

    public function deploymentOverride(string $key): ?string
    {
        if ($key !== FlashSaleRelease::KEY) {
            return null;
        }

        // The migration captured the legacy cohort. Deployment config can only shut it down.
        return match (trim((string) config('flashsale.buyer_release_override', ''))) {
            '', 'legacy' => null,
            default => 'off',
        };
    }

    private function evaluate(string $key, array $policy, ?int $tenantId, ?string $override = null): array
    {
        $bucket = $tenantId === null ? null : FlashSaleRelease::bucket($tenantId, $key);
        $blocked = match (true) {
            $tenantId === null => 'invalid_tenant',
            $override === 'off' => 'deployment_off',
            ! $policy['enabled'] => 'disabled',
            $this->expired($policy) => 'expired',
            in_array($tenantId, $policy['excluded_tenant_ids'], true) => 'excluded_tenant',
            default => null,
        };
        if ($blocked !== null) {
            return ['available' => false, 'reason' => $blocked, 'bucket' => $bucket];
        }
        if (in_array($tenantId, $policy['tenant_ids'], true)) {
            return ['available' => true, 'reason' => 'named_tenant', 'bucket' => $bucket];
        }
        $included = $bucket < $policy['percentage'];

        return ['available' => $included, 'reason' => $included ? 'percentage' : 'outside_cohort', 'bucket' => $bucket];
    }

    private function validTenant(?int $tenantId): bool
    {
        if ($tenantId === null || $tenantId < 1) {
            return false;
        }
        $current = $this->tenantContext->tenant();

        return $current === null
            ? $this->repository->tenantExists($tenantId)
            : (int) $current->getKey() === $tenantId && (bool) $current->is_active;
    }
}
