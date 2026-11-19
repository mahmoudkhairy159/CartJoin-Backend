<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Modules\Order\App\Contracts\OrderOperationsReadInterface;
use Modules\Order\App\Contracts\OrderOperationsReadRepositoryInterface;
use Modules\Order\App\Contracts\PhysicalTestProvenanceReadInterface;
use Modules\Order\App\DTOs\OrderOperationsBatch;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Payment\App\Contracts\OrderOperationsPaymentProvenanceReadInterface;

final readonly class OrderOperationsReadService implements OrderOperationsReadInterface
{
    public function __construct(private OrderOperationsReadRepositoryInterface $repository, private TenantContextInterface $context,
        private PhysicalTestProvenanceReadInterface $physical, private OrderOperationsPaymentProvenanceReadInterface $payment) {}

    public function placedBatch(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): OrderOperationsBatch
    {
        $this->scope($tenantId, $vendorId);
        $limit = max(1, min(200, $limit));
        $raw = $this->repository->placed($tenantId, $vendorId, $from, $toExclusive, $knowledgeAsOf, max(0, $afterId), $limit);

        return $this->batch($raw, $knowledgeAsOf, $afterId, $limit, false,
            $afterId === 0 ? $this->repository->coverage($tenantId, $vendorId, $from, $knowledgeAsOf) : []);
    }

    public function cancellationBatch(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): OrderOperationsBatch
    {
        $this->scope($tenantId, $vendorId);
        $limit = max(1, min(200, $limit));
        $raw = $this->repository->cancellation($tenantId, $vendorId, $from, $toExclusive, $knowledgeAsOf, max(0, $afterId), $limit);

        return $this->batch($raw, $knowledgeAsOf, $afterId, $limit, true,
            $afterId === 0 ? $this->repository->cancellationCoverage($tenantId, $vendorId, $from, $toExclusive, $knowledgeAsOf) : []);
    }

    public function forOrders(int $tenantId, array $orderIds, CarbonImmutable $knowledgeAsOf): array
    {
        abort_unless($this->context->id() === null || $this->context->id() === $tenantId, 404);
        abort_unless($tenantId > 0 && count($orderIds) <= 200
            && array_filter($orderIds, fn ($id): bool => ! is_int($id) || $id <= 0) === [], 422);

        return array_column($this->rows($this->repository->forOrders($tenantId, $orderIds, $knowledgeAsOf), $knowledgeAsOf), null, 'order_id');
    }

    private function batch(array $raw, CarbonImmutable $asOf, int $after, int $limit, bool $cancellation, array $coverage): OrderOperationsBatch
    {
        $more = count($raw) > $limit;
        $raw = array_slice($raw, 0, $limit);
        $rows = $this->rows($raw, $asOf);
        $last = $raw === [] ? null : $raw[array_key_last($raw)];

        return new OrderOperationsBatch($rows, $last === null ? $after : (int) ($cancellation ? $last->cursor_id : $last->order_id), $more,
            $coverage);
    }

    private function rows(array $raw, CarbonImmutable $asOf): array
    {
        $result = [];
        foreach (collect($raw)->groupBy('tenant_id') as $tenantId => $placed) {
            $ids = $placed->pluck('order_id')->map(fn ($id): int => (int) $id)->all();
            $facts = $this->repository->lifecycle((int) $tenantId, $ids, $asOf);
            $bindings = $this->repository->invoiceBindings((int) $tenantId, $ids, $asOf);
            $physical = $this->physical->forOrders((int) $tenantId, $ids, $asOf);
            $payment = $this->payment->forOrders((int) $tenantId, $placed->map(fn ($p): array => [
                'order_id' => (int) $p->order_id, 'invoice_id' => $p->invoice_id === null ? (isset($bindings[$p->order_id]) ? (int) $bindings[$p->order_id]->invoice_id : null) : (int) $p->invoice_id,
                'placement_recorded_at' => $p->recorded_at,
            ])->all(), $asOf);
            foreach ($placed as $p) {
                $lifecycle = $facts[$p->order_id] ?? [];
                $state = OrderStatusCode::from((int) $p->initial_status)->wireName();
                $complete = $p->occurred_at !== null && $state === 'pending' && count($lifecycle) <= 200;
                foreach ($lifecycle as $fact) {
                    if ($fact['from_status'] !== $state
                        || ($fact['occurred_at'] === null && ! $fact['physical_proven'])
                        || ($fact['occurred_at'] !== null && (CarbonImmutable::parse($fact['occurred_at'])->gte($asOf)
                            || CarbonImmutable::parse($fact['occurred_at'])->lt(CarbonImmutable::parse($p->occurred_at ?? $p->recorded_at))
                            || CarbonImmutable::parse($fact['occurred_at'])->gt(CarbonImmutable::parse($fact['recorded_at']))))) {
                        $complete = false;
                    }
                    $state = $fact['status'];
                }
                $result[] = ['order_id' => (int) $p->order_id, 'tenant_id' => (int) $p->tenant_id,
                    'vendor_id' => $p->vendor_id === null ? null : (int) $p->vendor_id,
                    'cursor_id' => isset($p->cursor_id) ? (int) $p->cursor_id : (int) $p->order_id,
                    'placement' => ['occurred_at' => $this->repository->iso($p->occurred_at), 'recorded_at' => $this->repository->iso($p->recorded_at),
                        'initial_status' => OrderStatusCode::from((int) $p->initial_status)->wireName()],
                    'lifecycle' => array_slice($lifecycle, 0, 200),
                    'coverage' => ['placement_proven' => $p->occurred_at !== null, 'owner_proven' => true,
                        'lifecycle_complete' => $complete, 'reason' => $complete ? null : 'incomplete_lifecycle'],
                    'is_test' => (bool) $p->is_test || in_array((int) $p->order_id, $physical, true) || ($payment[$p->order_id]['is_test'] ?? false),
                    'provenance_known' => (bool) ($payment[$p->order_id]['provenance_known'] ?? false)
                        && (! isset($bindings[$p->order_id]) || (bool) $bindings[$p->order_id]->is_proven)];
            }
        }

        usort($result, fn (array $left, array $right): int => $left['cursor_id'] <=> $right['cursor_id']);

        return $result;
    }

    private function scope(?int $tenantId, ?int $vendorId): void
    {
        abort_unless(($tenantId === null && $vendorId === null && $this->context->id() === null)
            || ($tenantId !== null && $this->context->id() === $tenantId), 404);
    }
}
