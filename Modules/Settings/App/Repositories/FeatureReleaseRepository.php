<?php

declare(strict_types=1);

namespace Modules\Settings\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Settings\App\Contracts\FeatureReleaseRepositoryInterface;
use Modules\Settings\App\Enums\FeatureReleaseStatus;
use Modules\Settings\App\Models\FeatureRelease;
use Modules\Settings\App\Models\FeatureReleaseRollout;
use Modules\Settings\App\Models\FeatureReleaseStage;
use Modules\Tenant\App\Models\Tenant;

final class FeatureReleaseRepository extends CustomBaseRepository implements FeatureReleaseRepositoryInterface
{
    public function model(): string
    {
        return FeatureRelease::class;
    }

    public function policy(string $key): ?FeatureRelease
    {
        return FeatureRelease::query()->useWritePdo()->where('key', $key)->first();
    }

    public function runtimePolicy(string $key, int $tenantId, bool $lock): ?FeatureRelease
    {
        $decision = DB::table('feature_release_tenants')->select('decision')
            ->whereColumn('feature_release_id', 'feature_releases.id')->where('tenant_id', $tenantId);

        return FeatureRelease::query()->useWritePdo()->select('feature_releases.*')
            ->selectSub($decision, 'audience_decision')->where('key', $key)
            ->when($lock, fn ($query) => $query->sharedLock())->first();
    }

    public function audience(FeatureRelease $release): array
    {
        $members = DB::table('feature_release_tenants')->useWritePdo()
            ->where('feature_release_id', $release->id)->orderBy('tenant_id')->get(['tenant_id', 'decision']);

        return [
            'tenant_ids' => $members->where('decision', 1)->pluck('tenant_id')->map('intval')->all(),
            'excluded_tenant_ids' => $members->where('decision', 2)->pluck('tenant_id')->map('intval')->all(),
        ];
    }

    public function savePolicy(FeatureRelease $release, array $before, array $policy): void
    {
        $oldMembers = $this->decisions($before);
        $newMembers = $this->decisions($policy);
        $changed = array_diff_assoc($newMembers, $oldMembers);
        if ($changed !== []) {
            // Checkout locks its tenant before reading the release under a
            // shared lock. Acquire new FK parents in the same order.
            $tenants = Tenant::withoutActiveScope()->whereKey(array_keys($changed))
                ->orderBy('id')->sharedLock()->get(['id', 'is_active'])->keyBy('id');
            foreach ($changed as $tenantId => $decision) {
                if (! $tenants->has($tenantId) || ($decision === 1 && ! $tenants[$tenantId]->is_active)) {
                    throw ValidationException::withMessages(['tenant_ids' => __('settings::feature_releases.inactive-pilot')]);
                }
            }
        }
        FeatureRelease::query()->whereKey($release->id)->lockForUpdate()->firstOrFail();
        if (! $release->update([
            'enabled' => $policy['enabled'],
            'percentage' => $policy['percentage'],
            'tenant_ids' => $policy['tenant_ids'],
            'owner' => $policy['owner'],
            'expires_at' => $policy['expires_at'],
            'managed' => $policy['managed'],
            'completed' => $policy['completed'],
        ])) {
            throw new \RuntimeException('Release policy was not saved.');
        }

        $audience = DB::table('feature_release_tenants')->where('feature_release_id', $release->id);
        $removed = array_diff_key($oldMembers, $newMembers);
        if ($removed !== []) {
            (clone $audience)->whereIn('tenant_id', array_keys($removed))->delete();
        }
        foreach (array_intersect_key($newMembers, $oldMembers) as $tenant => $decision) {
            if ($decision !== $oldMembers[$tenant]) {
                (clone $audience)->where('tenant_id', $tenant)->update(['decision' => $decision]);
            }
        }
        $rows = [];
        foreach (array_diff_key($newMembers, $oldMembers) as $tenant => $decision) {
            $rows[] = ['feature_release_id' => $release->id, 'tenant_id' => $tenant, 'decision' => $decision];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('feature_release_tenants')->insert($chunk);
        }
    }

    private function decisions(array $policy): array
    {
        return array_fill_keys($policy['tenant_ids'], 1) + array_fill_keys($policy['excluded_tenant_ids'], 2);
    }

    public function snapshots(FeatureRelease $release, array $revisions): array
    {
        return DB::table('feature_release_snapshots')->useWritePdo()->where('feature_release_id', $release->id)
            ->whereIn('revision', $revisions)->get()->keyBy('revision')->all();
    }

    public function saveSnapshot(FeatureRelease $release, int $revision, array $before, array $after): void
    {
        DB::table('feature_release_snapshots')->insert([
            'feature_release_id' => $release->id, 'revision' => $revision,
            'before_policy' => json_encode($before, JSON_THROW_ON_ERROR),
            'after_policy' => json_encode($after, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    public function latestRollout(FeatureRelease $release): ?FeatureReleaseRollout
    {
        return FeatureReleaseRollout::query()->useWritePdo()->where('feature_release_id', $release->id)->latest('id')->first();
    }

    public function rollout(FeatureRelease $release, int $id): FeatureReleaseRollout
    {
        return FeatureReleaseRollout::query()->useWritePdo()->where('feature_release_id', $release->id)->findOrFail($id);
    }

    public function createRollout(FeatureRelease $release, array $fields): FeatureReleaseRollout
    {
        $rollout = new FeatureReleaseRollout(['feature_release_id' => $release->id] + $fields);
        if (! $rollout->save()) {
            throw new \RuntimeException('Release rollout was not saved.');
        }

        return $rollout;
    }

    public function updateRollout(FeatureReleaseRollout $rollout, array $fields): void
    {
        if (! $rollout->update($fields)) {
            throw new \RuntimeException('Release rollout was not saved.');
        }
    }

    public function stages(FeatureReleaseRollout $rollout): Collection
    {
        return $rollout->stages()->useWritePdo()->get();
    }

    public function replaceStages(FeatureReleaseRollout $rollout, array $stages): void
    {
        // A draft contains at most twenty stages. Keep model vetoes inside the revision lock.
        if (! $rollout->wasRecentlyCreated) {
            foreach ($this->stages($rollout) as $previous) {
                if (! $previous->delete()) {
                    throw new \RuntimeException('Release stage replacement was not saved.');
                }
            }
        }

        foreach ($stages as $fields) {
            if (! $rollout->stages()->save(new FeatureReleaseStage($fields))) {
                throw new \RuntimeException('Release stage was not saved.');
            }
        }
    }

    public function markApplied(FeatureReleaseStage $stage, DateTimeInterface $appliedAt): void
    {
        if (! $stage->update(['applied_at' => $appliedAt])) {
            throw new \RuntimeException('Applied stage was not saved.');
        }
    }

    public function dueRollouts(): array
    {
        return FeatureReleaseRollout::query()->useWritePdo()
            ->whereIn('status', [FeatureReleaseStatus::SCHEDULED->value, FeatureReleaseStatus::ROLLING_OUT->value])
            ->where('next_stage_at', '<=', now())->orderBy('next_stage_at')->orderBy('id')->limit(100)
            ->get(['id', 'feature_release_id', 'next_stage_at'])->all();
    }

    public function keyForId(int $releaseId): ?string
    {
        return FeatureRelease::query()->useWritePdo()->whereKey($releaseId)->value('key');
    }

    public function tenantExists(int $tenantId): bool
    {
        return Tenant::query()->useWritePdo()->active()->whereKey($tenantId)->exists();
    }

    public function existingTenantIds(array $ids, bool $activeOnly = false): array
    {
        return Tenant::withoutActiveScope()->useWritePdo()->whereKey($ids)
            ->when($activeOnly, fn ($query) => $query->active())->pluck('id')->map('intval')->all();
    }
}
