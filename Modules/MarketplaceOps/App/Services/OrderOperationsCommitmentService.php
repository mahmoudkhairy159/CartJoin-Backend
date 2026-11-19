<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Modules\MarketplaceOps\App\Contracts\OrderOperationsCommitmentReadInterface;
use Modules\MarketplaceOps\App\Contracts\OrderOperationsCommitmentRepositoryInterface;
use Modules\MarketplaceOps\App\Contracts\ServiceTargetRepositoryInterface;
use Modules\MarketplaceOps\App\DTOs\OrderOperationsCommitmentBatch;
use Modules\MarketplaceOps\App\Models\OrderServiceTarget;
use Modules\Order\App\Contracts\OrderOperationsConfirmationReadInterface;

final readonly class OrderOperationsCommitmentService implements OrderOperationsCommitmentReadInterface
{
    public function __construct(private OrderOperationsCommitmentRepositoryInterface $repository, private TenantContextInterface $context,
        private OrderOperationsConfirmationReadInterface $confirmation, private ServiceTargetRepositoryInterface $targets) {}

    public function retain(OrderServiceTarget $target): void
    {
        $proof = $target->confirmed_at === null ? null : $this->confirmation->forOrder((int) $target->tenant_id, (int) $target->order_id, $target->confirmed_at);
        $policy = $proof === null ? null : $this->targets->acceptedPolicy((int) $target->tenant_id, (int) $target->vendor_id, $proof['occurred_at']);
        $hadPolicy = $proof !== null && $this->targets->hadPolicy((int) $target->tenant_id, $proof['occurred_at']);
        $this->repository->retain($target, $proof, $policy, $hadPolicy);
    }

    public function dueBatch(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): OrderOperationsCommitmentBatch
    {
        abort_unless(($tenantId === null && $vendorId === null && $this->context->id() === null)
            || ($tenantId !== null && $this->context->id() === $tenantId), 404);
        $limit = min(200, max(1, $limit));
        $rows = $this->repository->due($tenantId, $vendorId, $from, $toExclusive, $knowledgeAsOf, max(0, $afterId), $limit);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        $coverage = [];
        if ($afterId === 0) {
            $source = $this->confirmation->sourceCoverage($tenantId, $vendorId, $knowledgeAsOf);
            $projected = $this->repository->projectedCount($tenantId, $vendorId, $knowledgeAsOf);
            $missing = max(0, $source['confirmed_orders'] - $projected);
            $complete = $source['source_started'] && ! $source['legacy_scope_unresolved'] && $missing === 0;
            $coverage = ['complete' => $complete, 'rollout_at' => $source['rollout_at'],
                'legacy_scope_unresolved' => $source['legacy_scope_unresolved'], 'missing_projection' => $missing,
                'reason' => $complete ? null : 'commitment_source_incomplete'];
        }

        return new OrderOperationsCommitmentBatch($rows, $rows === [] ? $afterId : $rows[array_key_last($rows)]['cursor_id'], $more, $coverage);
    }

    public function forOrders(int $tenantId, array $orderIds, CarbonImmutable $knowledgeAsOf): array
    {
        abort_unless($this->context->id() === null || $this->context->id() === $tenantId, 404);
        abort_unless($tenantId > 0 && count($orderIds) <= 200
            && array_filter($orderIds, fn ($id): bool => ! is_int($id) || $id <= 0) === [], 422);

        return $this->repository->forOrders($tenantId, $orderIds, $knowledgeAsOf);
    }
}
