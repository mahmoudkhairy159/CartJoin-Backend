<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\App\DTOs\RetainedEvidenceBatch;
use Modules\Tenant\App\Contracts\MerchantLifecycleReadInterface;
use Modules\Tenant\App\Contracts\MerchantLifecycleRepositoryInterface;
use Modules\Tenant\App\Contracts\MerchantLifecycleWriteInterface;

final readonly class MerchantLifecycleService implements MerchantLifecycleReadInterface, MerchantLifecycleWriteInterface
{
    public function __construct(private MerchantLifecycleRepositoryInterface $repository, private TenantContextInterface $context) {}

    public function ownerAccess(int $tenantId, int $tenantAdminId): void
    {
        $this->scope($tenantId);
        $this->transaction();
        $this->repository->ownerAccess($tenantId, $tenantAdminId);
    }

    public function provisioned(int $tenantId, int $applicationId, int $mode): void
    {
        $this->scope($tenantId);
        $this->transaction();
        $this->repository->provisioned($tenantId, $applicationId, $mode);
    }

    public function inceptionsBatch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): RetainedEvidenceBatch
    {
        $this->scope($tenantId);
        $limit = min(200, max(1, $limit));
        $rows = $this->repository->batch($tenantId, $from, $toExclusive, $knowledgeAsOf, max(0, $afterId), $limit);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $summaries = $this->repository->summaries(array_map(fn ($r): int => (int) $r->tenant_id, $rows), $knowledgeAsOf);

        return new RetainedEvidenceBatch(array_values($summaries), $rows === [] ? $afterId : (int) $rows[array_key_last($rows)]->id,
            $more, $afterId === 0 ? $this->repository->coverage($tenantId, $knowledgeAsOf, $from) : []);
    }

    public function forTenants(array $tenantIds, CarbonImmutable $knowledgeAsOf): array
    {
        abort_unless(count($tenantIds) <= 200 && array_filter($tenantIds, fn ($id): bool => ! is_int($id) || $id < 1) === [], 422);
        if ($this->context->id() !== null) {
            abort_unless(array_diff($tenantIds, [$this->context->id()]) === [], 404);
        }

        return $this->repository->summaries($tenantIds, $knowledgeAsOf);
    }

    private function scope(?int $tenantId): void
    {
        abort_unless(($tenantId === null && $this->context->id() === null)
            || ($tenantId !== null && $tenantId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId)), 404);
    }

    private function transaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Merchant milestones belong to the actual producer transaction.');
        }
    }
}
