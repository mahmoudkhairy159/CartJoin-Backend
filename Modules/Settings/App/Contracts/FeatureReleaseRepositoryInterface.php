<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use Modules\Settings\App\Models\FeatureRelease;
use Modules\Settings\App\Models\FeatureReleaseRollout;

interface FeatureReleaseRepositoryInterface
{
    public function policy(string $key): ?FeatureRelease;

    public function runtimePolicy(string $key, int $tenantId, bool $lock): ?FeatureRelease;

    public function audience(FeatureRelease $release): array;

    public function savePolicy(FeatureRelease $release, array $before, array $policy): void;

    public function snapshots(FeatureRelease $release, array $revisions): array;

    public function saveSnapshot(FeatureRelease $release, int $revision, array $before, array $after): void;

    public function latestRollout(FeatureRelease $release): ?FeatureReleaseRollout;

    public function rollout(FeatureRelease $release, int $id): FeatureReleaseRollout;

    public function createRollout(FeatureRelease $release, array $fields): FeatureReleaseRollout;

    public function dueRollouts(): array;

    public function keyForId(int $releaseId): ?string;

    public function tenantExists(int $tenantId): bool;

    public function existingTenantIds(array $ids, bool $activeOnly = false): array;
}
