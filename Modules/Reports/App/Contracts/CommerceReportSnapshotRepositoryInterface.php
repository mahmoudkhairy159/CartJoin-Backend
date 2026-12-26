<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Reports\App\Models\CommerceReportSnapshot;

interface CommerceReportSnapshotRepositoryInterface
{
    public function replace(array $attributes): CommerceReportSnapshot;

    public function exact(?int $tenantId, string $type, string $granularity, string $start, string $end): ?CommerceReportSnapshot;

    public function approvedVendorIds(int $tenantId): Collection;

    public function pruneForTenant(int $tenantId): void;
}
