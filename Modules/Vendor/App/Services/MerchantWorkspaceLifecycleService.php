<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Modules\Core\App\DTOs\RetainedEvidenceBatch;
use Modules\Vendor\App\Contracts\MerchantWorkspaceLifecycleReadInterface;
use Modules\Vendor\App\Contracts\MerchantWorkspaceLifecycleRepositoryInterface;

final readonly class MerchantWorkspaceLifecycleService implements MerchantWorkspaceLifecycleReadInterface
{
    public function __construct(private MerchantWorkspaceLifecycleRepositoryInterface $repository, private TenantContextInterface $context) {}

    public function approvalsBatch(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): RetainedEvidenceBatch
    {
        $this->scope($tenantId, $vendorId);
        $limit = min(200, max(1, $limit));
        $rows = $this->repository->batch($tenantId, $vendorId, $from, $toExclusive, $knowledgeAsOf, max(0, $afterId), $limit);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $items = [];
        foreach ($rows as $row) {
            $summary = $this->repository->summaries((int) $row->tenant_id, [(int) $row->vendor_id], $knowledgeAsOf);
            $items[] = $summary[(int) $row->vendor_id];
        }

        return new RetainedEvidenceBatch($items, $rows === [] ? $afterId : (int) $rows[array_key_last($rows)]->id,
            $more, $afterId === 0 ? $this->repository->coverage($tenantId, $vendorId, $knowledgeAsOf, $from) : []);
    }

    public function forWorkspaces(int $tenantId, array $vendorIds, CarbonImmutable $knowledgeAsOf): array
    {
        $this->scope($tenantId, null);
        abort_unless(count($vendorIds) <= 200 && array_filter($vendorIds, fn ($id): bool => ! is_int($id) || $id < 1) === [], 422);

        return $this->repository->summaries($tenantId, $vendorIds, $knowledgeAsOf);
    }

    private function scope(?int $tenantId, ?int $vendorId): void
    {
        abort_unless(($tenantId === null && $vendorId === null && $this->context->id() === null)
            || ($tenantId !== null && $tenantId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId)), 404);
    }
}
