<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services\Generators;

use Carbon\CarbonImmutable;
use Modules\MarketplaceOps\App\Contracts\OrderOperationsCommitmentReadInterface;
use Modules\Order\App\Contracts\OrderOperationsReadInterface;
use Modules\Reports\App\Contracts\OrderOperationsAggregateInterface;
use Modules\Reports\App\Support\OrderOperationsAccumulator;
use Modules\Shipping\App\Contracts\HistoricalDispatchReadInterface;

/** Three independent populations; only source-owned, bounded historical reads enter the accumulator. */
final readonly class OrderOperationsGenerator implements OrderOperationsAggregateInterface
{
    public function __construct(private OrderOperationsReadInterface $orders, private HistoricalDispatchReadInterface $dispatch, private OrderOperationsCommitmentReadInterface $commitments) {}

    public function generateAt(?int $tenantId, ?int $vendorId, string $from, string $to, string $asOf): array
    {
        $start = CarbonImmutable::parse($from, 'UTC')->startOfDay();
        $end = CarbonImmutable::parse($to, 'UTC')->addDay()->startOfDay();
        $cutoff = CarbonImmutable::parse($asOf, 'UTC')->utc();
        if (! $cutoff->eq($cutoff->startOfDay()) || $start->gte($end) || $end->gt($cutoff) || $start->diffInDays($end) > 93) {
            throw new \DomainException('Operational report requires closed UTC days and a frozen midnight cutoff.');
        }
        $result = new OrderOperationsAccumulator($tenantId, $vendorId, $cutoff);
        $after = 0;
        do {
            $page = $this->orders->placedBatch($tenantId, $vendorId, $start, $end, $cutoff, $after, 200);
            $this->page($page->rows, $page->nextAfterId, $page->hasMore, $after);
            $result->sourceCoverage($page->coverage, 'placed');
            $groups = $this->groups($page->rows);
            foreach ($groups as $tenant => $ids) {
                $physical = $this->dispatch->forOrders($tenant, $ids, $cutoff);
                $clocks = $this->commitments->forOrders($tenant, $ids, $cutoff);
                foreach ($page->rows as $row) {
                    if ($row['tenant_id'] !== $tenant) {
                        continue;
                    }
                    $this->window($row['placement']['occurred_at'] ?? null, $start, $end);
                    $result->placed($row, $physical[$row['order_id']] ?? [], $clocks[$row['order_id']] ?? null);
                }
            }
            $after = $page->nextAfterId;
        } while ($page->hasMore);
        $after = 0;
        do {
            $page = $this->orders->cancellationBatch($tenantId, $vendorId, $start, $end, $cutoff, $after, 200);
            $this->page($page->rows, $page->nextAfterId, $page->hasMore, $after);
            $result->sourceCoverage($page->coverage, 'events');
            foreach ($page->rows as $row) {
                $this->cancelWindow($row, $start, $end, $cutoff);
                $result->cancellationEvent($row);
            }
            $after = $page->nextAfterId;
        } while ($page->hasMore);
        $after = 0;
        do {
            $page = $this->commitments->dueBatch($tenantId, $vendorId, $start, $end, $cutoff, $after, 200);
            $this->page($page->rows, $page->nextAfterId, $page->hasMore, $after);
            $result->sourceCoverage($page->coverage, 'due');
            foreach ($this->groups($page->rows) as $tenant => $ids) {
                $physical = $this->dispatch->forOrders($tenant, $ids, $cutoff);
                $orders = $this->orders->forOrders($tenant, $ids, $cutoff);
                foreach ($page->rows as $row) {
                    if ($row['tenant_id'] !== $tenant) {
                        continue;
                    }
                    $this->window($row['due_at'] ?? null, $start, $end);
                    $result->due($row, $orders[$row['order_id']] ?? null, $physical[$row['order_id']] ?? []);
                }
            }
            $after = $page->nextAfterId;
        } while ($page->hasMore);

        return $result->result();
    }

    private function page(array $rows, int $next, bool $more, int $after): void
    {
        if (count($rows) > 200 || $next < $after || ($more && $next <= $after) || ($rows !== [] && $next <= $after)) {
            throw new \DomainException('Operational source must advance its bounded cursor.');
        }
    }

    private function groups(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            if (! is_int($row['tenant_id'] ?? null) || ! is_int($row['order_id'] ?? null) || $row['tenant_id'] < 1 || $row['order_id'] < 1) {
                throw new \DomainException('Invalid operational source identity.');
            }
            $groups[$row['tenant_id']][] = $row['order_id'];
        }
        foreach ($groups as &$ids) {
            $ids = array_values(array_unique($ids));
        }

        return $groups;
    }

    private function window(mixed $time, CarbonImmutable $start, CarbonImmutable $end): void
    {
        // A null legacy occurrence remains source coverage, never a guessed date.
        if ($time === null) {
            return;
        }
        $instant = CarbonImmutable::parse($time, 'UTC');
        if ($instant->lt($start) || $instant->gte($end)) {
            throw new \DomainException('Operational source returned a fact outside its population.');
        }
    }

    private function cancelWindow(array $row, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $cutoff): void
    {
        foreach ($row['lifecycle'] ?? [] as $fact) {
            if (($fact['status'] ?? null) !== 'cancelled' || ! isset($fact['recorded_at'], $fact['occurred_at'])) {
                continue;
            }
            if (CarbonImmutable::parse($fact['recorded_at'], 'UTC')->gte($cutoff)) {
                continue;
            }
            $this->window($fact['occurred_at'], $start, $end);

            return;
        }
    }
}
