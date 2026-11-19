<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Unit;

use Carbon\CarbonImmutable;
use Modules\Reports\App\Support\OrderOperationsAccumulator;
use PHPUnit\Framework\TestCase;

final class OrderOperationsAggregationTest extends TestCase
{
    private function report(?int $vendor = null): OrderOperationsAccumulator
    {
        return new OrderOperationsAccumulator(1, $vendor, CarbonImmutable::parse('2026-11-19T00:00:00Z'));
    }

    private function order(int $id, ?int $vendor, array $events = [], string $placed = '2026-09-01T10:00:00Z'): array
    {
        return ['order_id' => $id, 'tenant_id' => 1, 'vendor_id' => $vendor, 'placement' => ['occurred_at' => $placed, 'recorded_at' => $placed, 'initial_status' => 'pending'],
            'lifecycle' => $events, 'coverage' => ['owner_proven' => true, 'placement_proven' => true, 'lifecycle_complete' => true, 'reason' => null], 'is_test' => false, 'provenance_known' => true];
    }

    private function event(string $status, string $from, string $time, string $actor = 'unknown', int $sequence = 2): array
    {
        return ['id' => $sequence, 'sequence' => $sequence, 'status' => $status, 'from_status' => $from, 'occurred_at' => $time, 'recorded_at' => $time, 'actor_kind' => $actor, 'source_is_test' => false];
    }

    private function incomplete(): array
    {
        return ['state' => 'incomplete', 'occurred_at' => null, 'recorded_at' => null, 'timing_source' => 'unknown', 'first_handoff_at' => null, 'handoff_state' => 'none', 'is_test' => false, 'coverage_complete' => true, 'reason' => null];
    }

    public function test_all_first_party_and_vendor_orders_remain_visible_and_cancellation_after_thirty_days_counts(): void
    {
        $r = $this->report();
        $cancelled = $this->order(1, null, [$this->event('cancelled', 'pending', '2026-11-10T12:00:00Z', 'customer')]);
        $r->placed($cancelled, $this->incomplete(), null);
        $r->placed($this->order(2, 8), $this->incomplete(), ['reason' => 'no_policy']);
        $out = $r->result();
        self::assertSame(['basis' => 'placed_child_orders', 'orders' => 2, 'first_party_orders' => 1, 'vendor_orders' => 1, 'complete' => true, 'available' => true], $out['population']);
        self::assertSame('50.00', $out['cancellation']['observed_share_pct']);
        self::assertSame(1, $out['cancellation']['pre_confirmation_orders']);
        self::assertSame(1, $out['cancellation']['actor_counts']['customer']);
        self::assertSame(1, $out['lifecycle_as_of']['open']);
        self::assertSame(1, $out['lifecycle_as_of']['terminal']);
        self::assertSame(['first_party_no_commitment' => 1, 'no_policy' => 1], $out['sla']['unmonitored_placed_orders']);
        self::assertFalse($out['sla']['available']);
        self::assertNull($out['sla']['on_time_share_pct']);
    }

    public function test_unknown_actor_is_neither_system_nor_vendor_fault_and_does_not_erase_known_cancellation(): void
    {
        $r = $this->report();
        $r->placed($this->order(1, 8, [$this->event('cancelled', 'pending', '2026-11-10T12:00:00Z')]), $this->incomplete(), null);
        $out = $r->result();
        self::assertSame('100.00', $out['cancellation']['observed_share_pct']);
        self::assertSame(1, $out['cancellation']['actor_counts']['unknown']);
        self::assertSame(0, $out['cancellation']['actor_counts']['system']);
        self::assertSame(0, $out['cancellation']['actor_counts']['vendor']);
    }

    public function test_later_retained_backdated_cancellation_cannot_enter_an_earlier_snapshot(): void
    {
        $r = $this->report();
        $event = $this->event('cancelled', 'pending', '2026-11-10T12:00:00Z', 'vendor');
        $event['recorded_at'] = '2026-11-19T00:00:00Z';
        $r->placed($this->order(1, 8, [$event]), $this->incomplete(), null);
        $out = $r->result();
        self::assertSame(0, $out['cancellation']['cancelled_orders']);
        self::assertNull($out['cancellation']['observed_share_pct']);
        self::assertSame(1, $out['lifecycle_as_of']['unknown']);
    }

    public function test_supported_first_party_dispatch_latency_does_not_require_a_vendor_sla(): void
    {
        $r = $this->report();
        $physical = ['state' => 'whole', 'occurred_at' => '2026-09-01T10:01:00Z', 'recorded_at' => '2026-09-01T10:01:01Z', 'is_test' => false, 'coverage_complete' => true];
        $r->placed($this->order(1, null), $physical, null);
        $out = $r->result();
        self::assertSame(1, $out['dispatch']['exact_time']);
        self::assertSame(60, $out['dispatch']['latency']['placement_to_dispatch']['p50_seconds']);
        self::assertSame(0, $out['dispatch']['latency']['confirmation_to_dispatch']['sample_count']);
        self::assertSame(1, $out['population']['first_party_orders']);
        self::assertNull($out['sla']['on_time_share_pct']);
    }

    public function test_pre_due_cancellation_requires_positive_no_handoff_proof_and_late_cancellation_cannot_erase_missed_due(): void
    {
        $r = $this->report();
        $due = ['order_id' => 1, 'tenant_id' => 1, 'vendor_id' => 8, 'due_at' => '2026-11-10T10:00:00Z', 'recorded_at' => '2026-09-01T10:00:00Z'];
        $r->due($due, $this->order(1, 8, [$this->event('cancelled', 'pending', '2026-11-09T10:00:00Z')]), $this->incomplete());
        $due['order_id'] = 2;
        $r->due($due, $this->order(2, 8, [$this->event('cancelled', 'pending', '2026-11-11T10:00:00Z')]), $this->incomplete());
        $out = $r->result();
        self::assertSame(2, $out['sla']['due_commitments']);
        self::assertSame(1, $out['sla']['cancelled_before_due']);
        self::assertSame(1, $out['sla']['assessable']);
        self::assertSame(1, $out['sla']['overdue_without_recorded_dispatch']);
        self::assertSame('0.00', $out['sla']['on_time_share_pct']);
        $unknown = $this->report();
        $physical = $this->incomplete();
        $physical['handoff_state'] = 'unknown';
        $due['order_id'] = 1;
        $unknown->due($due, $this->order(1, 8, [$this->event('cancelled', 'pending', '2026-11-09T10:00:00Z')]), $physical);
        self::assertSame(0, $unknown->result()['sla']['cancelled_before_due']);
        self::assertNull($unknown->result()['sla']['on_time_share_pct']);
    }

    public function test_exact_deadline_dispatch_is_on_time_and_test_orders_never_become_operational_denominators(): void
    {
        $r = $this->report();
        $due = ['order_id' => 1, 'tenant_id' => 1, 'vendor_id' => 8, 'due_at' => '2026-11-10T10:00:00Z', 'recorded_at' => '2026-09-01T10:00:00Z'];
        $physical = ['state' => 'whole', 'occurred_at' => '2026-11-10T10:00:00Z', 'recorded_at' => '2026-11-11T10:00:00Z', 'is_test' => false, 'coverage_complete' => true];
        $r->due($due, $this->order(1, 8), $physical);
        $test = $this->order(2, 8);
        $test['is_test'] = true;
        $r->placed($test, $physical, null);
        $due['order_id'] = 2;
        $r->due($due, $test, $physical);
        self::assertSame('100.00', $r->result()['sla']['on_time_share_pct']);
        self::assertSame(1, $r->result()['sla']['due_commitments']);
        self::assertSame(0, $r->result()['population']['orders']);
    }

    public function test_original_whole_receipt_survives_incomplete_refinement_without_granting_an_overall_sla_rate(): void
    {
        $r = $this->report();
        $physical = ['state' => 'whole', 'occurred_at' => '2026-09-02T10:00:00Z', 'recorded_at' => '2026-09-02T10:01:00Z',
            'timing_source' => 'receipt', 'coverage_complete' => false, 'is_test' => false];
        $r->placed($this->order(1, 8), $physical, null);
        $r->due(['tenant_id' => 1, 'order_id' => 1, 'vendor_id' => 8, 'due_at' => '2026-09-03T10:00:00Z', 'recorded_at' => '2026-09-01T10:00:00Z'], $this->order(1, 8), $physical);
        $out = $r->result();
        self::assertSame(1, $out['dispatch']['whole_order_dispatched']);
        self::assertSame(1, $out['dispatch']['exact_time']);
        self::assertSame(0, $out['dispatch']['unknown_state']);
        self::assertFalse($out['dispatch']['complete']);
        self::assertNull($out['sla']['on_time_share_pct']);
        self::assertSame(1, $out['sla']['unknown']);
    }

    public function test_observed_physical_state_with_unknown_occurrence_retains_progress_without_inventing_latency(): void
    {
        $r = $this->report();
        $fact = $this->event('shipped', 'pending', '2026-09-02T10:00:00Z');
        $fact['occurred_at'] = null;
        $fact['physical_proven'] = true;
        $physical = ['state' => 'whole', 'occurred_at' => null, 'recorded_at' => '2026-09-02T10:00:00Z', 'coverage_complete' => true, 'is_test' => false];
        $r->placed($this->order(1, null, [$fact]), $physical, null);
        $out = $r->result();
        self::assertSame(1, $out['lifecycle_as_of']['by_state']['shipped']);
        self::assertSame(0, $out['lifecycle_as_of']['unknown']);
        self::assertSame(1, $out['dispatch']['whole_order_dispatched']);
        self::assertSame(1, $out['dispatch']['unknown_time']);
        self::assertSame(0, $out['dispatch']['latency']['placement_to_dispatch']['sample_count']);
    }

    public function test_pre_rollout_and_unknown_legacy_windows_suppress_overall_rates_without_inventing_rows(): void
    {
        $r = $this->report();
        $r->sourceCoverage(['rollout_at' => '2026-11-18T10:00:00Z', 'complete' => false, 'legacy_window_uncovered' => true, 'unknown_placement_time' => 3], 'placed');
        $r->sourceCoverage(['complete' => false, 'unknown_placement_time' => 2], 'events');
        $r->placed($this->order(1, null), $this->incomplete(), null);
        $out = $r->result();
        self::assertNull($out['cancellation']['observed_share_pct']);
        self::assertFalse($out['population']['complete']);
        self::assertSame(1, $out['population']['orders']);
        self::assertSame(3, $out['coverage']['unknown_placement_time']);
        self::assertSame(2, $out['coverage']['source_populations']['events']['unknown_placement_time']);
        self::assertFalse($out['cancellation_event_counts']['complete']);
    }

    public function test_vendor_scope_rejects_another_frozen_owner_before_aggregating(): void
    {
        $this->expectException(\DomainException::class);
        $this->report(8)->placed($this->order(1, 9), $this->incomplete(), null);
    }

    public function test_event_date_population_is_independent_of_placed_population(): void
    {
        $r = $this->report();
        $r->cancellationEvent($this->order(1, 8, [$this->event('cancelled', 'pending', '2026-11-10T12:00:00Z', 'system')]));
        $out = $r->result();
        self::assertSame(1, $out['cancellation_event_counts']['count']);
        self::assertSame(1, $out['cancellation_event_counts']['actor_counts']['system']);
        self::assertSame(0, $out['population']['orders']);
        self::assertNull($out['cancellation']['observed_share_pct']);
    }
}
