<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

use Modules\Reports\App\Models\CommerceReportSnapshot;

interface CommerceReportSnapshotRepositoryInterface
{
    public function replace(array $attributes): CommerceReportSnapshot;

    public function exact(?int $tenantId, string $type, string $granularity, string $start, string $end): ?CommerceReportSnapshot;
}
