<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Core\App\DTOs\RetainedEvidenceBatch;

interface MerchantLifecycleReadInterface
{
    public function inceptionsBatch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): RetainedEvidenceBatch;

    public function forTenants(array $tenantIds, CarbonImmutable $knowledgeAsOf): array;
}
