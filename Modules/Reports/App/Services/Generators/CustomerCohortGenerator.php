<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services\Generators;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Modules\Cart\App\Contracts\CohortClaimFactsReadInterface;
use Modules\Order\App\Contracts\CohortPurchaseIdentityReadInterface;
use Modules\Order\App\Contracts\PhysicalTestProvenanceReadInterface;
use Modules\Payment\App\Contracts\CohortFundingReadInterface;
use Modules\Reports\App\Contracts\ReportGeneratorInterface;
use Modules\Reports\App\Support\CohortPeriod;
use Modules\User\App\Contracts\CohortAcquisitionReadInterface;

final readonly class CustomerCohortGenerator implements ReportGeneratorInterface
{
    public function __construct(private CohortAcquisitionReadInterface $acquisition, private CohortPurchaseIdentityReadInterface $identities,
        private CohortClaimFactsReadInterface $claims, private CohortFundingReadInterface $funding,
        private PhysicalTestProvenanceReadInterface $physicalTests) {}

    public function key(): string
    {
        return 'customer-cohorts';
    }

    public function generate(?int $tenantId, ?int $vendorId, string $periodStart, string $periodEnd): array
    {
        return $this->generateAt($tenantId, $vendorId, $periodStart, $periodEnd, CarbonImmutable::now('UTC')->startOfDay());
    }

    public function generateAt(?int $tenantId, ?int $vendorId, string $periodStart, string $periodEnd, CarbonInterface $asOf): array
    {
        $validated = CohortPeriod::fromInput(['period' => 'monthly', 'from' => $periodStart, 'to' => $periodEnd]);
        $period = new CohortPeriod($validated->from, $validated->to, CarbonImmutable::instance($asOf)->utc()->toDateTimeString());
        $cutoff = CarbonImmutable::parse($period->asOf, 'UTC');
        $coverage = array_fill_keys(['unknown_registration', 'unknown_relationships', 'unknown_purchase_identity', 'unknown_purchase_time', 'unknown_purchase_provenance', 'test_excluded', 'guest_purchase_groups'], 0);
        $groups = [];
        $after = 0;
        do {
            $batch = $this->identities->chunk($tenantId, $vendorId, $after);
            foreach ($batch as $row) {
                $after = (int) $row['order_id'];
                if (($row['original_invoice_id'] ?? null) === null && ($row['invoice_link_recorded_at'] ?? null) !== null && $row['invoice_link_recorded_at'] >= $period->asOf) {
                    $row['invoice_id'] = null;
                }
                $invoice = $row['identity_id'] ? $row['invoice_id'] : $row['legacy_invoice_id'];
                $group = $row['tenant_id'].':'.($invoice !== null ? 'invoice:'.$invoice : 'order:'.$row['order_id']);
                if (! isset($groups[$group])) {
                    $groups[$group] = ['rows' => [], 'funding' => $this->funding->forPurchase((int) $row['tenant_id'], $invoice === null ? null : (int) $invoice, $invoice === null ? (int) $row['order_id'] : null, $cutoff->subMicrosecond())];
                }
                $groups[$group]['rows'][] = $row;
            }
        } while (count($batch) === 200);
        $purchases = [];
        $uncertainBuyers = [];
        foreach ($groups as $group => $entry) {
            $funding = $entry['funding'];
            $state = $funding['state'];
            if ($state === 'unpaid') {
                continue;
            }
            $physicalTest = false;
            foreach (array_chunk($entry['rows'], 200) as $rows) {
                if ($this->physicalTests->forOrders((int) $rows[0]['tenant_id'], array_column($rows, 'order_id'), $cutoff) !== []) {
                    $physicalTest = true;
                    break;
                }
            }
            if ($state === 'test' || $physicalTest || collect($entry['rows'])->contains(fn ($r) => (bool) ($r['is_test'] ?? false) && ($r['recorded_at'] ?? $period->asOf) < $period->asOf)) {
                $coverage['test_excluded']++;

                continue;
            }
            if ($state === 'unknown_provenance') {
                $coverage['unknown_purchase_provenance']++;
            }
            if ($state === 'qualified') {
                $selected = array_filter($entry['rows'], fn ($row) => in_array((int) $row['order_id'], $funding['settled_order_ids'] ?? [], true));
                if (! $selected) {
                    continue;
                }
                $entry['rows'] = $selected;
            }
            $ids = [];
            $guest = false;
            $unknown = false;
            foreach ($entry['rows'] as $row) {
                if (! $row['identity_id'] || ! $row['recorded_at'] || $row['recorded_at'] >= $period->asOf || ($vendorId !== null && ! ($row['seller_proven'] ?? false))) {
                    $unknown = true;

                    continue;
                }
                $buyer = $row['user_id'];
                if ($row['is_guest']) {
                    $claim = $this->claims->owner((int) $row['tenant_id'], (int) $row['order_id'], $period->asOf);
                    if (! $claim || (int) $claim['guest_user_id'] !== (int) $buyer) {
                        $guest = true;

                        continue;
                    }
                    $buyer = $claim['buyer_user_id'];
                }
                if (! $buyer) {
                    $unknown = true;

                    continue;
                }
                $ids[(int) $buyer] = true;
            }
            if ($guest) {
                $coverage['guest_purchase_groups']++;
            }
            if ($unknown || count($ids) !== 1) {
                if (! $guest || $unknown) {
                    $coverage['unknown_purchase_identity']++;
                }

                continue;
            }
            $buyer = (int) array_key_first($ids);
            if ($state === 'unknown_provenance') {
                $uncertainBuyers[$buyer] = true;

                continue;
            }
            if ($state === 'unknown_time' || empty($funding['paid_at'])) {
                $coverage['unknown_purchase_time']++;
                $uncertainBuyers[$buyer] = true;

                continue;
            }
            try {
                $paid = CarbonImmutable::parse($funding['paid_at'], 'UTC');
            } catch (\Throwable) {
                $coverage['unknown_purchase_time']++;
                $uncertainBuyers[$buyer] = true;

                continue;
            }
            if ($paid->greaterThanOrEqualTo($cutoff)) {
                continue;
            }
            $purchases[$buyer][$group] = $paid;
        }
        $members = [];
        $activity = [];
        foreach ($purchases as $buyer => $events) {
            if (isset($uncertainBuyers[$buyer])) {
                continue;
            }
            $first = collect($events)->sortBy(fn ($date) => $date->getTimestamp())->first();
            $month = $first->format('Y-m');
            $members[$month][$buyer] = true;
            foreach ($events as $date) {
                $activity[$buyer][$date->format('Y-m')] = true;
            }
        }
        $cohorts = [];
        for ($month = CarbonImmutable::parse($period->from, 'UTC'); $month->toDateString() <= $period->to; $month = $month->addMonth()) {
            $buyers = array_keys($members[$month->format('Y-m')] ?? []);
            $cells = [];
            for ($offset = 1; $offset <= 12; $offset++) {
                $target = $month->addMonths($offset);
                $end = $target->addMonth();
                $observation = $target->greaterThanOrEqualTo($cutoff) ? 'future' : ($end->lessThanOrEqualTo($cutoff) ? 'complete' : 'partial');
                $count = $observation === 'future' ? null : count(array_filter($buyers, fn ($buyer) => isset($activity[$buyer][$target->format('Y-m')])));
                $cells[] = ['offset' => $offset, 'month' => $target->format('Y-m'), 'observation' => $observation, 'buyers' => $count,
                    'rate' => $observation === 'complete' && count($buyers) > 0 ? bcdiv(bcmul((string) $count, '100', 4), (string) count($buyers), 2) : null];
            }
            $cohorts[] = ['month' => $month->format('Y-m'), 'buyers' => count($buyers), 'cohort_complete' => $month->addMonth()->lessThanOrEqualTo($cutoff), 'cells' => $cells];
        }
        $counts = $vendorId === null ? $this->acquisition->counts($tenantId, $period->from, CarbonImmutable::parse($period->to)->addDay()->toDateTimeString(), $period->asOf) : null;
        $coverage['unknown_registration'] = $counts['unknown_registration'] ?? 0;
        $coverage['unknown_relationships'] = $counts['unknown_relationships'] ?? 0;

        return ['acquisition' => ['registrations' => ['available' => $vendorId === null, 'count' => $counts['registrations'] ?? null, 'origin' => $vendorId !== null ? 'not_applicable' : ($tenantId === null ? 'global_scope' : 'this_store')],
            'relationships' => ['available' => $vendorId === null, 'count' => $counts['relationships'] ?? null]], 'coverage' => $coverage, 'cohorts' => $cohorts,
            '_as_of' => $cutoff->toIso8601String(), '_definition_version' => 1];
    }
}
