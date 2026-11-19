<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Modules\Core\App\DTOs\RetainedEvidenceBatch;
use Modules\Subscription\App\Contracts\MerchantApplicationLifecycleReadInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationLifecycleRepositoryInterface;

final readonly class MerchantApplicationLifecycleService implements MerchantApplicationLifecycleReadInterface
{
    public function __construct(private MerchantApplicationLifecycleRepositoryInterface $repository, private TenantContextInterface $context) {}

    public function applicationsBatch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): RetainedEvidenceBatch
    {
        abort_unless(($tenantId === null && $this->context->id() === null)
            || ($tenantId !== null && $tenantId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId)), 404);
        $limit = min(200, max(1, $limit));
        $rows = $this->repository->batch($tenantId, $from, $toExclusive, $knowledgeAsOf, max(0, $afterId), $limit);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $items = $this->repository->summaries(array_map(fn ($r): int => (int) $r->application_id, $rows), $knowledgeAsOf);

        return new RetainedEvidenceBatch(array_values($items), $rows === [] ? $afterId : (int) $rows[array_key_last($rows)]->id,
            $more, $afterId === 0 ? $this->repository->coverage($tenantId, $knowledgeAsOf, $from) : []);
    }
}
