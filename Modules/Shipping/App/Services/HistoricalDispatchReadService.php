<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Modules\Order\App\Contracts\OrderOperationsPhysicalReceiptReadInterface;
use Modules\Shipping\App\Contracts\HistoricalDispatchReadInterface;
use Modules\Shipping\App\Contracts\HistoricalDispatchRepositoryInterface;

final readonly class HistoricalDispatchReadService implements HistoricalDispatchReadInterface
{
    public function __construct(private TenantContextInterface $context,
        private OrderOperationsPhysicalReceiptReadInterface $orders,
        private HistoricalDispatchRepositoryInterface $repository,
        private HistoricalDispatchEvaluator $evaluator) {}

    public function forOrders(int $tenantId, array $orderIds, CarbonImmutable $knowledgeAsOf): array
    {
        abort_if($tenantId < 1 || ($this->context->id() !== null && $this->context->id() !== $tenantId), 404);
        if (count($orderIds) > 200 || count(array_unique($orderIds)) !== count($orderIds)
            || array_filter($orderIds, fn ($id) => ! is_int($id) || $id < 1)) {
            throw new InvalidArgumentException('At most 200 distinct positive order IDs are required.');
        }
        if ($orderIds === []) {
            return [];
        }
        $orders = $this->orders->forOrders($tenantId, $orderIds, $knowledgeAsOf);
        $result = [];
        foreach ($orderIds as $orderId) {
            $result[$orderId] = $this->evaluator->evaluate($orders[$orderId] ?? null,
                $this->repository->forOrder($tenantId, $orderId, $knowledgeAsOf), $knowledgeAsOf);
        }

        return $result;
    }
}
