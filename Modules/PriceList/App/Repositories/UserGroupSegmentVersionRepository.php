<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Models\UserGroup;
use Modules\PriceList\App\Models\UserGroupSegmentVersion;

final class UserGroupSegmentVersionRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return UserGroupSegmentVersion::class;
    }

    public function group(int $tenantId, int $groupId, bool $lock = false): UserGroup
    {
        $query = UserGroup::withoutActiveScope()->where('tenant_id', $tenantId)->whereKey($groupId);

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

    public function version(int $tenantId, int $versionId): Builder
    {
        return UserGroupSegmentVersion::query()->where('tenant_id', $tenantId)->whereKey($versionId);
    }
}
