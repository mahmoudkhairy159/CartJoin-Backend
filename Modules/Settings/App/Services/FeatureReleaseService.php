<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\Settings\App\Exceptions\FeatureUnavailableException;
use Modules\Settings\App\Repositories\FeatureReleaseRepository;
use Modules\Settings\App\Support\FlashSaleRelease;

final readonly class FeatureReleaseService implements FeatureReleaseServiceInterface
{
    public const REVISION_GROUP = 'feature-release:'.FlashSaleRelease::KEY;

    public function __construct(
        private FeatureReleaseRepository $repository,
        private ReferenceDataCache $cache,
        private SettingRevisions $revisions,
        private TenantContextInterface $tenantContext,
    ) {}

    public function allows(?int $tenantId): bool
    {
        $override = $this->deploymentOverride();
        if ($override === 'off' || ! $this->validTenant($tenantId)) {
            return false;
        }

        $policy = $override === 'legacy' ? FlashSaleRelease::legacySnapshot() : $this->snapshot(DB::transactionLevel() > 0);

        return $this->evaluate($policy, $tenantId, null)['available'];
    }

    public function assertAvailable(int $tenantId): void
    {
        if (! $this->allows($tenantId)) {
            throw new FeatureUnavailableException('tenant.flash-sales.create', 'release_unavailable');
        }
    }

    public function detail(): array
    {
        $snapshot = $this->snapshot();
        $override = $this->deploymentOverride();

        return [
            'key' => FlashSaleRelease::KEY,
            'label' => __('settings::feature_releases.flash-sales-buyer.label'),
            'description' => __('settings::feature_releases.flash-sales-buyer.description'),
            'enabled' => $snapshot['enabled'],
            'percentage' => $snapshot['percentage'],
            'tenant_ids' => $snapshot['tenant_ids'],
            'owner' => $snapshot['owner'],
            'expires_at' => $snapshot['expires_at'],
            'expired' => $this->expired($snapshot),
            'source' => $snapshot['source'],
            'deployment_override' => $override,
            'revision' => $this->revisions->current(self::REVISION_GROUP, null),
        ];
    }

    public function preview(int $tenantId, ?array $candidate = null): array
    {
        $snapshot = $candidate === null ? $this->snapshot() : $this->normalize($candidate);
        $resolvedTenant = $this->validTenant($tenantId) ? $tenantId : null;

        return [
            'tenant_id' => $tenantId,
            'configured' => $this->evaluate($snapshot, $resolvedTenant, null),
            'effective' => $this->evaluate($snapshot, $resolvedTenant, $this->deploymentOverride()),
        ];
    }

    public function save(array $values, string $reason, int $revision): void
    {
        $this->write($this->normalize($values) + ['managed' => true], $reason, $revision);
    }

    public function restore(int $entry, string $reason, int $revision): void
    {
        $previous = $this->revisions->previousValues(self::REVISION_GROUP, null, $entry, false);
        abort_if($previous === [], 422);

        $this->write($previous, $reason, $revision, true);
    }

    private function write(array $values, string $reason, int $revision, bool $restoring = false): void
    {
        DB::transaction(function () use ($values, $reason, $revision, $restoring): void {
            $head = $this->revisions->lock(self::REVISION_GROUP, null, $revision);
            $before = $this->snapshot(lock: true);
            unset($before['source']);
            $after = array_replace($before, $values);

            // A seeded legacy cohort may contain IDs reserved for future tenants.
            // Keep those IDs, while requiring newly added pilots to exist.
            $added = array_values(array_diff($after['tenant_ids'], $before['tenant_ids']));
            if (! $restoring && $added !== [] && array_diff($added, $this->repository->existingTenantIds($added)) !== []) {
                throw ValidationException::withMessages(['tenant_ids' => __('settings::feature_releases.unknown-tenant')]);
            }

            $changes = [];
            foreach ($after as $field => $value) {
                if ($before[$field] !== $value) {
                    $changes[$field] = ['old' => $before[$field], 'new' => $value];
                }
            }
            if ($changes === []) {
                return;
            }

            $this->repository->savePolicy($after);
            $this->revisions->record($head, $changes, reason: $reason);
        }, 3);
    }

    private function normalize(array $values): array
    {
        return [
            'enabled' => (bool) $values['enabled'],
            'percentage' => (int) $values['percentage'],
            'tenant_ids' => FlashSaleRelease::sortedTenantIds($values['tenant_ids']),
            'owner' => $values['owner'] ?? null,
            'expires_at' => isset($values['expires_at']) ? Date::parse($values['expires_at'])->utc()->toIso8601String() : null,
        ];
    }

    private function snapshot(bool $lock = false): array
    {
        $saved = $this->cache->remember('feature-releases', null, FlashSaleRelease::KEY, function () use ($lock): ?array {
            $row = $this->repository->policy($lock);

            return $row === null ? null : [
                'enabled' => $row->enabled,
                'percentage' => $row->percentage,
                'tenant_ids' => $row->tenant_ids,
                'owner' => $row->owner,
                'expires_at' => $row->expires_at?->utc()->toIso8601String(),
                'managed' => $row->managed,
                'source' => $row->managed ? 'database' : 'legacy_snapshot',
            ];
        });

        return $saved ?? FlashSaleRelease::legacySnapshot() + ['source' => 'legacy_environment'];
    }

    private function evaluate(array $policy, ?int $tenantId, ?string $override): array
    {
        $bucket = $tenantId !== null ? FlashSaleRelease::bucket($tenantId) : null;
        if ($override === 'legacy') {
            $policy = FlashSaleRelease::legacySnapshot();
        }
        $reason = match (true) {
            $tenantId === null => 'invalid_tenant',
            $override === 'off' => 'deployment_off',
            ! $policy['enabled'] => 'disabled',
            $this->expired($policy) => 'expired',
            default => null,
        };
        if ($reason !== null) {
            return ['available' => false, 'reason' => $reason, 'bucket' => $bucket];
        }

        if (in_array($tenantId, $policy['tenant_ids'], true)) {
            return ['available' => true, 'reason' => 'named_tenant', 'bucket' => $bucket];
        }

        $included = $bucket < $policy['percentage'];

        return ['available' => $included, 'reason' => $included ? 'percentage' : 'outside_cohort', 'bucket' => $bucket];
    }

    private function expired(array $policy): bool
    {
        return $policy['expires_at'] !== null && Date::parse($policy['expires_at'])->lte(now());
    }

    private function deploymentOverride(): ?string
    {
        $override = trim((string) config('flashsale.buyer_release_override', ''));

        return match ($override) {
            '' => null,
            'legacy' => 'legacy',
            default => 'off',
        };
    }

    private function validTenant(?int $tenantId): bool
    {
        if ($tenantId === null || $tenantId < 1) {
            return false;
        }

        $currentTenant = $this->tenantContext->tenant();

        return $currentTenant === null
            ? $this->repository->tenantExists($tenantId)
            : (int) $currentTenant->getKey() === $tenantId && (bool) $currentTenant->is_active;
    }
}
