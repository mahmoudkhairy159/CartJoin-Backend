<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Core\App\DTOs\RetainedEvidenceBatch;

interface MerchantWorkspaceLifecycleReadInterface
{
    public function approvalsBatch(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): RetainedEvidenceBatch;

    public function forWorkspaces(int $tenantId, array $vendorIds, CarbonImmutable $knowledgeAsOf): array;
}
