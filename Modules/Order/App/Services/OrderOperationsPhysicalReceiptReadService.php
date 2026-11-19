<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Modules\Order\App\Contracts\OrderOperationsPhysicalReceiptReadInterface;
use Modules\Order\App\Contracts\OrderOperationsReadRepositoryInterface;
use Modules\Order\App\Enums\OrderStatusCode;

final readonly class OrderOperationsPhysicalReceiptReadService implements OrderOperationsPhysicalReceiptReadInterface
{
    public function __construct(private OrderOperationsReadRepositoryInterface $repository, private TenantContextInterface $context) {}

    public function forOrders(int $tenantId, array $orderIds, CarbonImmutable $knowledgeAsOf): array
    {
        abort_unless($this->context->id() === null || $this->context->id() === $tenantId, 404);
        abort_unless($tenantId > 0 && count($orderIds) <= 200
            && array_filter($orderIds, fn ($id): bool => ! is_int($id) || $id <= 0) === [], 422);
        $facts = $this->repository->lifecycle($tenantId, $orderIds, $knowledgeAsOf);
        $receipts = $this->repository->physicalReceipts($tenantId, $orderIds, $knowledgeAsOf);
        $result = [];
        foreach ($this->repository->forOrders($tenantId, $orderIds, $knowledgeAsOf) as $p) {
            $state = OrderStatusCode::from((int) $p->initial_status)->wireName();
            $complete = $p->occurred_at !== null && $state === 'pending' && count($facts[$p->order_id] ?? []) <= 200;
            foreach ($facts[$p->order_id] ?? [] as $fact) {
                if ($fact['from_status'] !== $state || ($fact['occurred_at'] === null && ! $fact['physical_proven'])
                    || ($fact['occurred_at'] !== null && (CarbonImmutable::parse($fact['occurred_at'])->gte($knowledgeAsOf)
                        || CarbonImmutable::parse($fact['occurred_at'])->lt(CarbonImmutable::parse($p->occurred_at ?? $p->recorded_at))
                        || CarbonImmutable::parse($fact['occurred_at'])->gt(CarbonImmutable::parse($fact['recorded_at']))))) {
                    $complete = false;
                }
                $state = $fact['status'];
            }
            $result[(int) $p->order_id] = ['tenant_id' => $tenantId, 'order_id' => (int) $p->order_id,
                'vendor_id' => $p->vendor_id === null ? null : (int) $p->vendor_id,
                'ordered_at' => $this->repository->iso($p->occurred_at),
                'placement_recorded_at' => $this->repository->iso($p->recorded_at),
                'placement_proven' => $p->occurred_at !== null, 'lifecycle_complete' => $complete,
                'lifecycle_status' => $complete ? $state : null, 'receipts' => $receipts[$p->order_id] ?? [],
                'cancellation_checks' => array_values(array_filter($facts[$p->order_id] ?? [], fn ($f): bool => $f['status'] === 'cancelled'))];
        }

        return $result;
    }
}
