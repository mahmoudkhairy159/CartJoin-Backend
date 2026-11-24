<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Settings\App\Contracts\FeaturePolicyRepositoryInterface;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Settings\App\Exceptions\FeatureUnavailableException;
use Modules\Settings\App\Models\SettingRevisionHead;
use Modules\Settings\App\Support\SettingsAuditLogger;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Support\PackageFeatureCatalog;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\Tenant\App\Enums\CommerceMode;

final readonly class FeaturePolicyService implements FeaturePolicyServiceInterface
{
    public const REVISION_GROUP = 'feature-policies';

    public function __construct(
        private FeaturePolicyRepositoryInterface $repository,
        private EntitlementServiceInterface $entitlements,
        private CommercePolicyInterface $commerce,
        private SettingsAuditLogger $audit,
        private SettingRevisions $revisions,
        private FeatureReleaseServiceInterface $releases,
    ) {}

    public function tenantAccess(int $tenantId, callable $allows): array
    {
        $permissions = [
            'tenant.catalog.import' => ['catalog.products.import'],
            'tenant.catalog.export' => ['catalog.products.export'],
            'tenant.reviews.respond' => ['reviews.respond'],
            'tenant.questions.answer' => ['reviews.respond'],
            'tenant.coupons.create' => ['coupons.create', 'coupons.update'],
            'tenant.flash-sales.create' => ['flash-sales.create', 'flash-sales.update', 'flash-sales.activate', 'flash-sales.approve-proposals'],
            'tenant.webhooks.create' => ['webhooks.create', 'webhooks.update', 'webhooks.test'],
            'tenant.catalog.create' => ['catalog.products.create'],
            'tenant.catalog.publish' => ['catalog.products.publish'],
            'tenant.staff.activate' => ['tenant-admins.create', 'tenant-admins.update', 'tenant-admins.destroy', 'tenant-admins.import'],
            'tenant.vendors.approve' => ['tenant-vendors.approve'],
        ];
        $capacityActions = [
            'tenant.catalog.create' => 'products',
            'tenant.staff.activate' => 'staff',
            'tenant.vendors.approve' => 'vendors',
        ];
        $package = $this->package($tenantId);
        $policies = $this->repository->defaults($tenantId);
        $usage = $this->entitlements->quotaUsage($tenantId);
        $actions = [];
        $quotas = [];

        foreach ($permissions as $key => $required) {
            if (array_filter($required, $allows) === []) {
                continue;
            }
            $resource = $capacityActions[$key] ?? null;
            if ($resource !== null) {
                $quotas[$resource] = $usage[$resource];
            }
            $reason = match (true) {
                PackageFeatureCatalog::audience($key) !== null => $this->policyReason(
                    $this->packageReason($package, $key, 'tenant'),
                    $this->settings($policies, $key),
                    null,
                ),
                ! $package['service_available'] => 'service_restricted',
                $resource === 'vendors' && ! $package['marketplace_allowed'] => 'marketplace_required',
                $resource !== null && $usage[$resource]['remaining'] === 0 => 'capacity_exceeded',
                $resource === 'vendors' && $this->vendorPlatformLimitReached($usage[$resource]['used']) => 'platform_capacity_exceeded',
                default => 'included',
            };
            $actions[] = ['key' => $key, 'available' => $reason === 'included', 'reason' => $reason];
        }

        $flashSalePolicy = $this->policyReason(
            $this->packageReason($package, 'tenant.flash-sales.create', 'tenant'),
            $this->settings($policies, 'tenant.flash-sales.create'),
            null,
        );
        $releaseAllowed = null;
        foreach ([
            'tenant.flash-sales.draft' => ['flash-sales.create'],
            'tenant.flash-sales.publish' => ['flash-sales.activate'],
            'tenant.flash-sales.expand' => ['flash-sales.update', 'flash-sales.approve-proposals'],
        ] as $key => $required) {
            if (array_filter($required, $allows) === []) {
                continue;
            }
            $reason = $flashSalePolicy;
            if ($reason === 'included' && $key !== 'tenant.flash-sales.draft') {
                $releaseAllowed ??= $this->releases->allows($tenantId);
                $reason = $releaseAllowed ? 'included' : 'release_unavailable';
            }
            $actions[] = ['key' => $key, 'available' => $reason === 'included', 'reason' => $reason];
        }

        return ['actions' => $actions, 'quotas' => (object) $quotas];
    }

    private function vendorPlatformLimitReached(int $used): bool
    {
        $limit = (int) app(PlatformSettingServiceInterface::class)->get('max_vendors_per_tenant');

        return $limit > 0 && $used >= $limit;
    }

    public function listPolicies(int $tenantId): array
    {
        $policies = $this->repository->defaults($tenantId);
        $package = $this->package($tenantId);

        return array_map(
            fn (array $definition): array => $this->featureRow($definition, $package, $policies),
            PackageFeatureCatalog::definitions(),
        );
    }

    public function updateDefault(int $tenantId, string $key, bool $masterEnabled, bool $defaultEnabled, int $revision, string $reason): array
    {
        $definition = $this->definition($key);

        return DB::transaction(function () use ($tenantId, $key, $definition, $masterEnabled, $defaultEnabled, $revision, $reason): array {
            $this->repository->lockTenant($tenantId);
            $head = $this->revisions->lock(self::REVISION_GROUP, $tenantId, $revision);
            $package = $this->package($tenantId);
            if ($masterEnabled && $defaultEnabled) {
                $this->assertGrant($package, $key);
            }
            $policies = $this->repository->defaults($tenantId);
            $before = $this->settings($policies, $key);
            $after = ['master_enabled' => $masterEnabled, 'default_enabled' => $defaultEnabled];
            if ($before !== $after) {
                $this->repository->saveDefault($tenantId, $key, $masterEnabled, $defaultEnabled);
                $this->auditChange($head, 'feature_policy.defaults', $tenantId, $key, $before, $after, $reason);
                $policies[$key] = $after;
            }

            return ['data' => $this->featureRow($definition, $package, $policies), 'revision' => $head->revision];
        }, 3);
    }

    public function listSubjects(int $tenantId, string $key, string $search): array
    {
        $audience = $this->subjectAudience($key);
        $subjects = $this->repository->subjects($tenantId, $audience, $search);
        $overrides = $this->repository->overrides($tenantId, $audience, $key, array_column($subjects, 'id'));
        $policy = $this->settings($this->repository->defaults($tenantId), $key);
        $packageReason = $this->packageReason($this->package($tenantId), $key, $audience);

        return array_map(
            fn (object $subject): array => $this->subjectRow($subject, $packageReason, $policy, $overrides[$subject->id] ?? null),
            $subjects,
        );
    }

    public function updateSubject(int $tenantId, string $key, int $subjectId, ?bool $enabled, int $revision, string $reason): array
    {
        $audience = $this->subjectAudience($key);

        return DB::transaction(function () use ($tenantId, $key, $audience, $subjectId, $enabled, $revision, $reason): array {
            $this->repository->lockTenant($tenantId);
            $subject = $this->repository->subject($tenantId, $audience, $subjectId)
                ?? throw new ModelNotFoundException;
            $head = $this->revisions->lock(self::REVISION_GROUP, $tenantId, $revision);
            $package = $this->package($tenantId);
            if ($enabled === true) {
                $this->assertGrant($package, $key);
            }
            $old = $this->repository->overrides($tenantId, $audience, $key, [$subjectId])[$subjectId] ?? null;
            if ($old !== $enabled) {
                $this->repository->saveOverride($tenantId, $audience, $key, $subjectId, $enabled);
                $this->auditChange($head, 'feature_policy.'.$audience, $tenantId, $key.':'.$subjectId, $old, $enabled, $reason);
            }

            return ['data' => $this->subjectRow(
                $subject,
                $this->packageReason($package, $key, $audience),
                $this->settings($this->repository->defaults($tenantId), $key),
                $enabled,
            ), 'revision' => $head->revision];
        }, 3);
    }

    public function vendorAccess(int $tenantId, int $vendorId, bool $canRespondToReviews): array
    {
        return $this->subjectAccess(
            $tenantId,
            'vendor',
            $vendorId,
            $canRespondToReviews ? [] : ['vendor.reviews.respond', 'vendor.questions.answer'],
        );
    }

    public function customerAccess(int $tenantId, int $userId): array
    {
        return $this->subjectAccess($tenantId, 'customer', $userId);
    }

    public function assertAvailable(int $tenantId, string $key, ?int $subjectId = null): void
    {
        $audience = PackageFeatureCatalog::audience($key);
        if ($audience === null) {
            throw new FeatureUnavailableException($key, 'not_included');
        }

        // Owning writes use the same tenant-first lock as policy and billing changes.
        if (DB::transactionLevel() > 0) {
            $this->repository->lockTenant($tenantId);
        }

        $subject = $audience === 'tenant' || $subjectId === null ? null : $this->repository->subject($tenantId, $audience, $subjectId);
        if ($audience !== 'tenant' && ! ($subject?->eligible ?? false)) {
            throw new FeatureUnavailableException($key, 'subject_unavailable');
        }

        $reason = $this->packageReason($this->package($tenantId), $key, $audience);
        if ($reason !== 'included') {
            throw new FeatureUnavailableException($key, $reason);
        }

        $policy = $this->settings($this->repository->defaults($tenantId), $key);
        if ($audience === 'tenant') {
            $reason = $this->policyReason($reason, $policy, null);
        } else {
            $override = $this->repository->overrides($tenantId, $audience, $key, [$subjectId])[$subjectId] ?? null;
            $reason = $this->policyReason($reason, $policy, $override);
        }
        if ($reason !== 'included') {
            throw new FeatureUnavailableException($key, $reason);
        }
    }

    private function subjectAccess(int $tenantId, string $audience, int $subjectId, array $permissionDenied = []): array
    {
        $package = $this->package($tenantId);
        $policies = $this->repository->defaults($tenantId);
        $subject = $this->repository->subject($tenantId, $audience, $subjectId);
        $eligible = (bool) ($subject?->eligible ?? false);
        $overrides = $eligible ? $this->repository->subjectOverrides($tenantId, $audience, $subjectId) : [];

        $features = [];
        foreach (PackageFeatureCatalog::keys() as $key) {
            if (PackageFeatureCatalog::audience($key) !== $audience) {
                continue;
            }

            $reason = in_array($key, $permissionDenied, true)
                ? 'permission_required'
                : $this->subjectReason(
                    $this->packageReason($package, $key, $audience),
                    $eligible,
                    $this->settings($policies, $key),
                    $overrides[$key] ?? null,
                );
            $features[] = ['key' => $key, 'available' => $reason === 'included', 'reason' => $reason];
        }

        return $features;
    }

    private function package(int $tenantId): array
    {
        $package = $this->entitlements->packageFeatureAccess($tenantId);
        $package['marketplace_allowed'] = $package['marketplace_allowed']
            && $this->commerce->mode($tenantId) === CommerceMode::MARKETPLACE;

        return $package;
    }

    private function packageReason(array $package, string $key, string $audience): string
    {
        return match (true) {
            ! in_array($key, $package['keys'], true) => 'not_included',
            ! $package['service_available'] && ($key !== 'tenant.catalog.export' || ($package['service_state'] ?? null) === 'tenant_inactive') => 'service_restricted',
            $audience === 'vendor' && ! $package['marketplace_allowed'] => 'marketplace_required',
            default => 'included',
        };
    }

    private function policyReason(string $packageReason, array $policy, ?bool $override): string
    {
        return match (true) {
            $packageReason !== 'included' => $packageReason,
            ! $policy['master_enabled'] => 'master_disabled',
            $override === false => 'override_disabled',
            $override === null && ! $policy['default_enabled'] => 'default_disabled',
            default => 'included',
        };
    }

    private function featureRow(array $definition, array $package, array $policies): array
    {
        $key = $definition['key'];
        $policy = $this->settings($policies, $key);
        $reason = $this->policyReason($this->packageReason($package, $key, $definition['audience']), $policy, null);

        return $definition + $policy + [
            'granted' => in_array($key, $package['keys'], true),
            'available' => $reason === 'included',
            'reason' => $reason,
        ];
    }

    private function subjectRow(object $subject, string $packageReason, array $policy, ?bool $override): array
    {
        $reason = $this->subjectReason($packageReason, (bool) $subject->eligible, $policy, $override);

        return [
            'id' => (int) $subject->id,
            'name' => (string) ($subject->name ?? $subject->id),
            'enabled' => $override,
            'available' => $reason === 'included',
            'reason' => $reason,
        ];
    }

    private function subjectReason(string $packageReason, bool $eligible, array $policy, ?bool $override): string
    {
        return ! $eligible
            ? 'subject_unavailable' : $this->policyReason($packageReason, $policy, $override);
    }

    private function settings(array $policies, string $key): array
    {
        return [
            'master_enabled' => $policies[$key]['master_enabled'] ?? true,
            'default_enabled' => $policies[$key]['default_enabled'] ?? true,
        ];
    }

    private function definition(string $key): array
    {
        foreach (PackageFeatureCatalog::definitions() as $definition) {
            if ($definition['key'] === $key) {
                return $definition;
            }
        }

        throw new ModelNotFoundException;
    }

    private function subjectAudience(string $key): string
    {
        $audience = PackageFeatureCatalog::audience($key);
        if ($audience === null || $audience === 'tenant') {
            throw new ModelNotFoundException;
        }

        return $audience;
    }

    private function assertGrant(array $package, string $key): void
    {
        if (! in_array($key, $package['keys'], true)) {
            throw ValidationException::withMessages(['feature' => __('settings::feature_policies.reasons.not_included')]);
        }
    }

    private function auditChange(SettingRevisionHead $head, string $scope, int $tenantId, string $key, mixed $old, mixed $new, string $reason): void
    {
        $changes = [$key => ['old' => $old, 'new' => $new]];
        $this->revisions->record($head, $changes, reason: $reason);
        DB::afterCommit(fn () => $this->audit->logWrite($scope, $tenantId, $changes));
    }
}
