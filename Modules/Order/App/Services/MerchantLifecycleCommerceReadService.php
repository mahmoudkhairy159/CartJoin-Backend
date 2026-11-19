<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Modules\Order\App\Contracts\MerchantLifecycleCommerceReadInterface;
use Modules\Order\App\Contracts\MerchantLifecycleCommerceRepositoryInterface;
use Modules\Order\App\Contracts\OrderOperationsReadInterface;
use Modules\Order\App\DTOs\PhysicalFulfillmentData;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Payment\App\Contracts\MerchantFundingReadInterface;

/** Pure bounded read: neither current financial state nor current order status is evidence. */
final readonly class MerchantLifecycleCommerceReadService implements MerchantLifecycleCommerceReadInterface
{
    public function __construct(private MerchantLifecycleCommerceRepositoryInterface $records, private OrderOperationsReadInterface $orders, private MerchantFundingReadInterface $funding, private TenantContextInterface $context) {}

    public function forMerchant(int $tenantId, ?int $vendorId, CarbonImmutable $inceptionAt, CarbonImmutable $knowledgeAsOf): array
    {
        abort_unless($tenantId > 0 && ($vendorId === null || $vendorId > 0) && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
        $inceptionAt = $inceptionAt->utc();
        $knowledgeAsOf = $knowledgeAsOf->utc();
        $placementRollout = $this->records->rolloutAt('placement');
        $fundingRollout = $this->funding->rolloutAt();
        $physicalRollout = $this->records->rolloutAt('physical');
        $activityBaseline = $this->covered($inceptionAt, $knowledgeAsOf, [$placementRollout, $fundingRollout]);
        $physicalBaseline = $this->covered($inceptionAt, $knowledgeAsOf, [$placementRollout, $physicalRollout]);
        $unknown = ['funded_purchase' => 0, 'complete_dispatch' => 0, 'complete_delivery' => 0];
        $candidates = ['funded_purchase' => [], 'complete_dispatch' => [], 'complete_delivery' => []];
        $months = [];
        $unknownTime = 0;
        $unknownProvenance = 0;
        $tests = 0;
        $cursor = 0;
        do {
            $page = $this->records->placements($tenantId, $vendorId, $knowledgeAsOf, $cursor);
            $ids = array_map(fn ($r): int => (int) $r->order_id, $page);
            $owners = $this->orders->forOrders($tenantId, $ids, $knowledgeAsOf);
            $funded = $this->funding->forOrders($tenantId, $ids, $knowledgeAsOf);
            $receipts = $this->records->receipts($tenantId, $ids, $knowledgeAsOf);
            $bindings = $this->records->bindings($tenantId, $ids, $knowledgeAsOf);
            foreach ($page as $p) {
                $cursor = (int) $p->order_id;
                $owner = $owners[$cursor] ?? null;
                $finance = $funded[$cursor] ?? ['state' => 'unknown'];
                if (($owner['is_test'] ?? false) || $finance['state'] === 'test') {
                    $tests++;

                    continue;
                }
                if ($owner === null || ! ($owner['provenance_known'] ?? false)) {
                    $unknownProvenance++;
                    foreach ($unknown as &$n) {
                        $n++;
                    }
                    unset($n);

                    continue;
                }
                if ($p->occurred_at === null) {
                    $unknownTime++;
                    foreach ($unknown as &$n) {
                        $n++;
                    }
                    unset($n);

                    continue;
                }
                $placed = CarbonImmutable::parse($p->occurred_at, 'UTC');
                if ($placed->gte($knowledgeAsOf) || $placed->gt(CarbonImmutable::parse($p->recorded_at, 'UTC'))) {
                    $unknownTime++;
                    foreach ($unknown as &$n) {
                        $n++;
                    }
                    unset($n);

                    continue;
                }
                if ($finance['state'] === 'unknown') {
                    $unknown['funded_purchase']++;
                    $unknownProvenance++;
                }
                if ($finance['state'] === 'observed') {
                    $occurred = CarbonImmutable::parse($finance['occurred_at'], 'UTC');
                    if (! $this->originalTarget($p, $bindings[$cursor] ?? null, $finance) || $occurred->lt($placed)) {
                        $unknown['funded_purchase']++;
                        $unknownProvenance++;
                    } elseif ($occurred->gte($inceptionAt)) {
                        $candidates['funded_purchase'][] = $finance;
                        $months[$occurred->format('Y-m')] = true;
                    }
                }
                foreach ($receipts[$cursor] ?? [] as $r) {
                    $milestone = match ((int) $r->target_status) {
                        OrderStatusCode::SHIPPED->value => 'complete_dispatch',OrderStatusCode::DELIVERED->value => 'complete_delivery',default => null
                    };
                    if ($milestone === null) {
                        continue;
                    }
                    try {
                        $items = PhysicalFulfillmentData::normalizeItems(json_decode($r->quantity_snapshot, true, 512, JSON_THROW_ON_ERROR));
                        $valid = hash_equals($r->items_hash, hash('sha256', json_encode($items, JSON_THROW_ON_ERROR))) && array_filter($items, fn ($i): bool => $i['vendor_id'] !== ($p->vendor_id === null ? null : (int) $p->vendor_id)) === [];
                    } catch (\Throwable) {
                        $valid = false;
                    }
                    if (! $valid) {
                        $unknown[$milestone]++;
                        $unknownProvenance++;

                        continue;
                    }
                    $precise = $r->precise_recorded_at !== null;
                    $recorded = CarbonImmutable::parse($precise ? $r->precise_recorded_at : $r->recorded_at, 'UTC');
                    $at = $precise ? $r->precise_occurred_at : null;
                    if ($at !== null) {
                        $time = CarbonImmutable::parse($at, 'UTC');
                        if ($time->lt($placed) || $time->gt($recorded) || $time->gte($knowledgeAsOf)) {
                            $unknown[$milestone]++;
                            $unknownTime++;

                            continue;
                        }
                        if ($time->lt($inceptionAt)) {
                            continue;
                        }
                    } elseif ($recorded->lt($inceptionAt)) {
                        continue;
                    }
                    if (! $precise || $at === null) {
                        $unknownTime++;
                        $unknown[$milestone]++;
                    }
                    $candidates[$milestone][] = ['occurred_at' => $at === null ? null : $this->iso(CarbonImmutable::parse($at, 'UTC')), 'recorded_at' => $this->iso($recorded), 'precise' => $precise && $at !== null];
                }
            }
        } while (count($page) === 200);
        $milestones = [];
        foreach ($candidates as $key => $facts) {
            $baseline = $key === 'funded_purchase' ? $activityBaseline : $physicalBaseline;
            $complete = $baseline && $unknown[$key] === 0;
            usort($facts, fn ($a, $b) => strcmp($a['occurred_at'] ?? $a['recorded_at'], $b['occurred_at'] ?? $b['recorded_at']));
            if ($facts === []) {
                $milestones[$key] = ['state' => $complete ? 'not_observed' : 'unknown', 'occurred_at' => null, 'recorded_at' => null, 'first_proven' => false, 'coverage_complete' => $complete];
            } else {
                $first = $facts[0];
                $milestones[$key] = ['state' => 'observed', 'occurred_at' => $first['occurred_at'], 'recorded_at' => $first['recorded_at'], 'first_proven' => $complete && ($first['precise'] ?? true), 'coverage_complete' => $complete];
            }
        }
        $activityComplete = $activityBaseline && $unknown['funded_purchase'] === 0;
        $complete = $activityComplete && $physicalBaseline && $unknownTime === 0 && $unknownProvenance === 0;
        $rollouts = array_filter([$placementRollout, $fundingRollout, $physicalRollout]);
        sort($rollouts);
        $activityMonths = array_keys($months);
        sort($activityMonths);

        return ['milestones' => $milestones, 'activity_months' => $activityMonths, 'coverage' => ['complete' => $complete, 'activity_complete' => $activityComplete, 'source_rollout_at' => count($rollouts) === 3 ? $this->iso(CarbonImmutable::parse(end($rollouts), 'UTC')) : null, 'unknown_baseline' => (! $activityBaseline || ! $physicalBaseline) ? 1 : 0, 'unknown_time' => $unknownTime, 'unknown_provenance' => $unknownProvenance, 'test_excluded' => $tests, 'reason' => $complete ? null : 'source_incomplete']];
    }

    private function originalTarget(object $placement, ?object $binding, array $fact): bool
    {
        $funded = CarbonImmutable::parse($fact['recorded_at'], 'UTC');
        $invoice = $placement->invoice_id === null ? null : (int) $placement->invoice_id;
        if ($binding !== null && CarbonImmutable::parse($binding->recorded_at, 'UTC')->lte($funded)) {
            if (! (bool) $binding->is_proven || ($invoice !== null && $invoice !== (int) $binding->invoice_id)) {
                return false;
            }
            $invoice = (int) $binding->invoice_id;
        }

        return $invoice === null ? $fact['invoice_id'] === null && $fact['target_order_id'] === (int) $placement->order_id : $fact['invoice_id'] === $invoice && $fact['target_order_id'] === null;
    }

    private function covered(CarbonImmutable $from, CarbonImmutable $asOf, array $rollouts): bool
    {
        foreach ($rollouts as $rollout) {
            if ($rollout === null) {
                return false;
            }
            $at = CarbonImmutable::parse($rollout, 'UTC');
            if ($at->gt($from) || $at->gte($asOf)) {
                return false;
            }
        }

        return true;
    }

    private function iso(CarbonImmutable $value): string
    {
        return $value->utc()->format('Y-m-d\TH:i:s.uP');
    }
}
