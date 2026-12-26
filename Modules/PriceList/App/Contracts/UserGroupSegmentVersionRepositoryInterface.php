<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Modules\PriceList\App\Models\UserGroup;
use Modules\PriceList\App\Models\UserGroupSegmentVersion;

interface UserGroupSegmentVersionRepositoryInterface
{
    public function group(int $tenantId, int $groupId, bool $lock = false): UserGroup;

    public function current(int $tenantId, int $groupId): ?UserGroupSegmentVersion;

    public function activeVersions(int $tenantId): iterable;

    public function publish(UserGroup $group, array $attributes): UserGroupSegmentVersion;

    public function replaceAutomatic(UserGroupSegmentVersion $version, QueryBuilder $matches, CarbonImmutable $at): void;

    public function recordFailure(int $tenantId, int $versionId, CarbonImmutable $evaluatedAt): void;
}
