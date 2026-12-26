<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Contracts\UserGroupSegmentVersionRepositoryInterface;
use Modules\PriceList\App\Models\UserGroup;
use Modules\PriceList\App\Models\UserGroupSegmentVersion;

final class UserGroupSegmentVersionRepository extends CustomBaseRepository implements UserGroupSegmentVersionRepositoryInterface
{
    public function model(): string
    {
        return UserGroupSegmentVersion::class;
    }

    public function group(int $tenantId, int $groupId, bool $lock = false): UserGroup
    {
        $query = UserGroup::query()->where('tenant_id', $tenantId)->whereKey($groupId);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    public function current(int $tenantId, int $groupId): ?UserGroupSegmentVersion
    {
        return UserGroupSegmentVersion::query()->where('tenant_id', $tenantId)
            ->where('user_group_id', $groupId)->latest('revision')->first();
    }

    public function activeVersions(int $tenantId): iterable
    {
        $latest = UserGroupSegmentVersion::query()->where('user_group_segment_versions.tenant_id', $tenantId)
            ->join('user_groups as g', fn ($join) => $join->on('g.id', '=', 'user_group_segment_versions.user_group_id')
                ->on('g.tenant_id', '=', 'user_group_segment_versions.tenant_id'))->whereNull('g.archived_at')
            ->groupBy('g.id')->selectRaw('MAX(user_group_segment_versions.id)');

        return UserGroupSegmentVersion::query()->where('tenant_id', $tenantId)->whereIn('id', $latest)->lazyById(100);
    }

    private function version(int $tenantId, int $versionId): Builder
    {
        return UserGroupSegmentVersion::query()->where('tenant_id', $tenantId)->whereKey($versionId);
    }

    public function publish(UserGroup $group, array $attributes): UserGroupSegmentVersion
    {
        $version = new UserGroupSegmentVersion(['tenant_id' => $group->tenant_id, 'user_group_id' => $group->id] + $attributes);
        if (! $version->save()) {
            throw new \RuntimeException(__('basemodule::app.create-failed'));
        }

        return $version;
    }

    public function replaceAutomatic(UserGroupSegmentVersion $version, QueryBuilder $matches, CarbonImmutable $at): void
    {
        $groupId = (int) $version->user_group_id;
        DB::table('user_group_members')->where('user_group_id', $groupId)
            ->whereNotNull('segment_version_id')->delete();
        $eligible = DB::query()->fromSub($matches, 'matches')->whereNotExists(
            fn (QueryBuilder $excluded) => $excluded->selectRaw('1')->from('user_group_member_exclusions')
                ->where('user_group_id', $groupId)->whereColumn('tenant_customer_id', 'matches.tenant_customer_id')
        )->whereNotExists(
            fn (QueryBuilder $existing) => $existing->selectRaw('1')->from('user_group_members')
                ->where('user_group_id', $groupId)->whereColumn('user_id', 'matches.user_id')
        );
        DB::table('user_group_members')->insertUsing(
            ['user_group_id', 'user_id', 'tenant_customer_id', 'segment_version_id', 'evaluated_at'],
            $eligible->selectRaw('?, matches.user_id, matches.tenant_customer_id, ?, ?', [$groupId, $version->id, $at]),
        );
        $count = DB::query()->fromSub($matches, 'matches')->count();
        if (! $version->update(['match_count' => $count, 'evaluated_at' => $at, 'evaluation_failed_at' => null])) {
            throw new \RuntimeException(__('basemodule::app.update-failed'));
        }
    }

    public function recordFailure(int $tenantId, int $versionId, CarbonImmutable $evaluatedAt): void
    {
        $this->version($tenantId, $versionId)
            ->where(fn ($query) => $query->whereNull('evaluated_at')->orWhere('evaluated_at', '<=', $evaluatedAt))
            ->update(['evaluation_failed_at' => $evaluatedAt]);
    }
}
