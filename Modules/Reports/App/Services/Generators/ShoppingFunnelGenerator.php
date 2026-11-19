<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services\Generators;

use Carbon\CarbonImmutable;
use Modules\Order\App\Contracts\PhysicalTestProvenanceReadInterface;
use Modules\Payment\App\Contracts\CohortFundingReadInterface;
use Modules\Reports\App\Contracts\ShoppingFunnelAggregateInterface;
use Modules\Storefront\App\Contracts\ShoppingFunnelReadInterface;

/** Counts admitted recorded journeys, never people, customer identities or attributed revenue. */
final readonly class ShoppingFunnelGenerator implements ShoppingFunnelAggregateInterface
{
    private const STAGES = ['product_viewed', 'item_added', 'checkout_submitted', 'purchase_placed', 'purchase_funded'];

    public function __construct(private ShoppingFunnelReadInterface $facts, private CohortFundingReadInterface $funding, private PhysicalTestProvenanceReadInterface $physicalTests) {}

    public function generateAt(?int $tenantId, ?int $vendorId, string $from, string $to, string $asOf): array
    {
        $cutoff = CarbonImmutable::parse($asOf, 'UTC');
        if (! $cutoff->eq($cutoff->startOfDay())) {
            throw new \DomainException('Funnel cutoff must be UTC midnight.');
        }
        $source = $this->facts->coverage($tenantId, $vendorId, $cutoff);
        $start = CarbonImmutable::parse($from, 'UTC')->startOfDay();
        $end = CarbonImmutable::parse($to, 'UTC')->addDay()->startOfDay();
        $rollout = $source['rollout_at'] === null ? null : CarbonImmutable::parse($source['rollout_at'], 'UTC');
        $retained = CarbonImmutable::parse($source['retained_from'], 'UTC');
        $before = $rollout === null ? (int) $start->diffInDays($end) : $this->daysBefore($start, $end, $rollout);
        $expired = $this->daysBefore($start, $end, $retained);
        $population = ['admitted' => 0, 'observed' => 0, 'mature' => 0, 'provisional' => 0];
        $ordered = $raw = array_fill(0, 5, 0);
        $coverage = ['collection_started_at' => $rollout?->toIso8601String(), 'retained_from' => $retained->toIso8601String(),
            'retention_days' => (int) $source['retention_days'], 'collection_enabled' => (bool) $source['collection_enabled'],
            'before_collection_days' => $before, 'expired_entry_days' => $expired,
            'unknown_linkage_journeys' => 0, 'test_excluded_journeys' => 0, 'provenance_not_established_journeys' => 0,
            'collection_ended_early_journeys' => 0, 'event_limited_journeys' => 0, 'complete' => $rollout !== null && $before === 0 && $expired === 0];
        $after = 0;
        do {
            $batch = $this->facts->chunk($tenantId, $vendorId, $from, $to, $cutoff, $after, 200);
            foreach ($batch as $journey) {
                if ((int) $journey['id'] <= $after) {
                    throw new \DomainException('Journey reader must advance its bounded cursor.');
                }
                $after = (int) $journey['id'];
                if ($tenantId !== null && (int) $journey['tenant_id'] !== $tenantId) {
                    throw new \DomainException('Journey scope mismatch.');
                }
                $admitted = CarbonImmutable::parse($journey['admitted_at'], 'UTC');
                $expiry = CarbonImmutable::parse($journey['expires_at'], 'UTC');
                if ($admitted->lt($start) || $admitted->gte($end) || $admitted->gte($cutoff)
                    || CarbonImmutable::parse($journey['observed_at'], 'UTC')->gte($cutoff)) {
                    continue;
                }
                if (! $expiry->eq($admitted->addHours(24))) {
                    throw new \DomainException('Journey horizon mismatch.');
                }
                $boundary = CarbonImmutable::parse($journey['collection_ends_at'], 'UTC')->min($expiry);
                $limited = ! empty($journey['event_limit_reached']) && ! empty($journey['event_limit_reached_at'])
                    && CarbonImmutable::parse($journey['event_limit_reached_at'], 'UTC')->lt($cutoff);
                if ($limited) {
                    $boundary = $boundary->min(CarbonImmutable::parse($journey['event_limit_reached_at'], 'UTC'));
                }
                $effective = $boundary->min($cutoff);
                $analysis = $this->journey($journey, $vendorId, $admitted, $effective);
                if ($analysis['test']) {
                    $coverage['test_excluded_journeys']++;

                    continue;
                }
                $population['admitted']++;
                $population['observed'] += (int) in_array(true, $analysis['raw'], true);
                $population[$expiry->lte($cutoff) ? 'mature' : 'provisional']++;
                if ($boundary->lt($expiry) && $boundary->lt($cutoff)) {
                    $coverage['collection_ended_early_journeys']++;
                }
                $coverage['unknown_linkage_journeys'] += (int) $analysis['unknown'];
                $coverage['event_limited_journeys'] += (int) $limited;
                $coverage['provenance_not_established_journeys'] += (int) ! $analysis['provenance'];
                foreach (range(0, 4) as $index) {
                    $ordered[$index] += (int) ($analysis['prefix'] > $index);
                    $raw[$index] += (int) $analysis['raw'][$index];
                }
            }
        } while (count($batch) === 200);
        $coverage['complete'] = $coverage['complete'] && $coverage['unknown_linkage_journeys'] === 0 && $coverage['collection_ended_early_journeys'] === 0 && $coverage['event_limited_journeys'] === 0;
        $coverage['reason'] = $rollout === null ? 'not_started' : ($expired > 0 ? 'outside_retention'
            : ($before > 0 ? 'before_rollout' : ($coverage['event_limited_journeys'] > 0 ? 'event_limit_reached' : ($coverage['collection_ended_early_journeys'] > 0 ? 'collection_ended_early'
                : ($coverage['unknown_linkage_journeys'] > 0 ? 'unknown_linkage' : ($population['admitted'] === 0 ? 'no_eligible_participation' : null))))));
        $final = $population['provisional'] === 0 && $coverage['complete'];
        $stages = [];
        foreach (self::STAGES as $index => $stage) {
            $stages[] = ['stage' => $stage, 'journeys' => $ordered[$index], 'raw_journeys' => $raw[$index],
                'missing_prior_journeys' => $raw[$index] - $ordered[$index],
                'rate_from_view' => $final ? $this->rate($ordered[$index], $ordered[0]) : null,
                'rate_from_previous' => $final ? $this->rate($ordered[$index], $ordered[max(0, $index - 1)]) : null];
        }

        return ['unit' => 'recorded_journeys', 'horizon_hours' => 24, 'population' => $population, 'stages' => $stages, 'coverage' => $coverage];
    }

    private function journey(array $journey, ?int $vendorId, CarbonImmutable $admitted, CarbonImmutable $end): array
    {
        $result = ['raw' => array_fill(0, 5, false), 'prefix' => 0, 'test' => (bool) $journey['is_test'], 'unknown' => false, 'provenance' => false];
        $events = $journey['events'];
        usort($events, fn ($a, $b) => $a['sequence'] <=> $b['sequence']);
        $sequence = 0;
        $view = null;
        $added = $submissions = $orderedSubmissions = $fundingCache = [];
        foreach ($events as $event) {
            if ((int) $event['sequence'] <= $sequence) {
                throw new \DomainException('Retained event sequence must be unique.');
            }
            $sequence = (int) $event['sequence'];
            $at = CarbonImmutable::parse($event['occurred_at'], 'UTC');
            $observed = CarbonImmutable::parse($event['observed_at'], 'UTC');
            if ($at->lt($admitted) || $at->gte($end) || $observed->gte($end)) {
                continue;
            }
            $index = array_search($event['kind'], self::STAGES, true);
            if ($index === false || $index > 3) {
                $result['unknown'] = true;

                continue;
            }
            if ($vendorId !== null && ! in_array($vendorId, $event['vendor_ids'], true)) {
                throw new \DomainException('Projected event seller mismatch.');
            }
            $result['test'] = $result['test'] || (bool) $event['is_test'];
            $result['raw'][$index] = true;
            $cart = isset($event['cart_id']) ? (int) $event['cart_id'] : null;
            if ($index === 0) {
                $view ??= $at;
                $result['prefix'] = max(1, $result['prefix']);
            }
            if ($index === 1 && $cart !== null && $cart > 0 && $view !== null && $at->gte($view)) {
                $added[$cart] = $at;
                $result['prefix'] = max(2, $result['prefix']);
            }
            if ($index === 2) {
                $submissions[(int) $event['id']] = ['cart' => $cart, 'at' => $at];
                if ($cart !== null && isset($added[$cart]) && $at->gte($added[$cart])) {
                    $orderedSubmissions[(int) $event['id']] = ['cart' => $cart, 'at' => $at];
                    $result['prefix'] = max(3, $result['prefix']);
                }
            }
            if ($index !== 3) {
                continue;
            }
            if (empty($event['invoice_id'])) {
                $result['unknown'] = true;

                continue;
            }
            $childIds = array_values(array_unique(array_map(fn ($child) => (int) $child['order_id'], $event['child_orders'])));
            foreach (array_chunk($childIds, 200) as $ids) {
                if ($this->physicalTests->forOrders((int) $journey['tenant_id'], $ids, $end) !== []) {
                    $result['test'] = true;
                }
            }
            if ($result['test']) {
                continue;
            }
            $receipt = isset($event['submission_receipt_id']) ? (int) $event['submission_receipt_id'] : null;
            $submission = $receipt === null ? null : ($submissions[$receipt] ?? null);
            $linked = $submission !== null && $cart !== null && $cart > 0 && $submission['cart'] === $cart && $at->gte($submission['at']);
            if (! $linked) {
                $result['unknown'] = true;
            }
            $orderedPlacement = $linked && isset($orderedSubmissions[$receipt]);
            if ($orderedPlacement) {
                $result['prefix'] = max(4, $result['prefix']);
            }
            // Payment's read port is inclusive; the optional collection boundary is strictly exclusive.
            $funded = $fundingCache[$event['invoice_id']] ??= $this->funding->forPurchase((int) $journey['tenant_id'], (int) $event['invoice_id'], null, $end->subMicrosecond());
            if ($funded['state'] === 'test') {
                $result['test'] = true;

                continue;
            }
            if (str_starts_with($funded['state'], 'unknown')) {
                $result['unknown'] = true;

                continue;
            }
            if ($funded['state'] !== 'qualified') {
                continue;
            }
            if (empty($funded['paid_at'])) {
                $result['unknown'] = true;

                continue;
            }
            $paid = CarbonImmutable::parse($funded['paid_at'], 'UTC');
            if ($paid->lt($at) || $paid->gte($end)) {
                $result['unknown'] = true;

                continue;
            }
            if ($vendorId !== null) {
                $own = array_column(array_filter($event['child_orders'], fn ($child) => $child['vendor_id'] === $vendorId), 'order_id');
                if (empty(array_intersect($own, $funded['settled_order_ids']))) {
                    continue;
                }
            }
            $result['raw'][4] = true;
            $result['provenance'] = true;
            if ($orderedPlacement) {
                $result['prefix'] = 5;
            }
        }

        return $result;
    }

    private function rate(int $number, int $denominator): ?string
    {
        return $denominator > 0 ? bcdiv(bcmul((string) $number, '100', 4), (string) $denominator, 2) : null;
    }

    private function daysBefore(CarbonImmutable $from, CarbonImmutable $end, CarbonImmutable $boundary): int
    {
        $seconds = max(0, $boundary->min($end)->getTimestamp() - $from->getTimestamp());

        return intdiv($seconds + 86399, 86400);
    }
}
