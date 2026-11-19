<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Core\App\DTOs\RetainedEvidenceBatch;

interface MerchantBillingLifecycleRepositoryInterface extends MerchantBillingLifecycleWriteInterface
{
    public function episodesBatch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId, int $limit): RetainedEvidenceBatch;

    public function eventsBatch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId, int $limit): RetainedEvidenceBatch;
}
