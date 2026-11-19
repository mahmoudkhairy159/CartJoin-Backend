<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Core\App\DTOs\RetainedEvidenceBatch;

interface MerchantApplicationLifecycleReadInterface
{
    public function applicationsBatch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): RetainedEvidenceBatch;
}
