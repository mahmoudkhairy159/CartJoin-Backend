<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\Settings\App\Models\FeatureRelease;
use Modules\Settings\App\Models\FeatureReleaseRollout;
use Modules\Settings\App\Models\FeatureReleaseStage;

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

    public function updateRollout(FeatureReleaseRollout $rollout, array $fields): void;

    /** @return Collection<int, FeatureReleaseStage> */
    public function stages(FeatureReleaseRollout $rollout): Collection;

    public function replaceStages(FeatureReleaseRollout $rollout, array $stages): void;

    public function markApplied(FeatureReleaseStage $stage, DateTimeInterface $appliedAt): void;

    public function dueRollouts(): array;

    public function keyForId(int $releaseId): ?string;

    public function tenantExists(int $tenantId): bool;

    public function existingTenantIds(array $ids, bool $activeOnly = false): array;
}
