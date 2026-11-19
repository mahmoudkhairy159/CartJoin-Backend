<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Unit;

use Carbon\CarbonImmutable;
use Modules\Reports\App\Support\MerchantLifecycleAccumulator;
use PHPUnit\Framework\TestCase;

final class MerchantLifecycleAggregationTest extends TestCase
{
    private function report(bool $vendor = false): MerchantLifecycleAccumulator
    {
        return new MerchantLifecycleAccumulator($vendor, CarbonImmutable::parse('2026-11-19T00:00:00Z'));
    }

    private function row(int $tenant, ?int $vendor = null, string $inception = '2026-08-01T10:00:00Z'): array
    {
        return ['tenant_id' => $tenant, 'vendor_id' => $vendor, 'occurred_at' => $inception, 'recorded_at' => $inception,
            'is_test' => false, 'provenance_known' => true, 'baseline_proven' => true, 'coverage' => ['complete' => true]];
    }

    private function facts(): array
    {
        return array_fill_keys(MerchantLifecycleAccumulator::MILESTONES,
            ['state' => 'not_observed', 'occurred_at' => null, 'recorded_at' => null, 'first_proven' => false, 'coverage_complete' => true]);
    }

    public function test_activity_and_month_zero_repeat_have_distinct_denominators_and_no_false_churn(): void
    {
        $report = $this->report();
        $report->merchant('businesses', $this->row(1), $this->facts(), ['2026-08', '2026-09'], true);
        $report->merchant('businesses', $this->row(2), $this->facts(), ['2026-09'], true);
        $out = $report->result();
        $cohort = $out['commercial_retention']['businesses']['cohorts'][0];
        self::assertSame(2, $cohort['merchants']);
        self::assertSame(1, $cohort['month_zero_active']);
        self::assertSame(2, $cohort['cells'][1]['active']);
        self::assertSame(1, $cohort['cells'][1]['repeat_active']);
        self::assertSame('100.00', $cohort['cells'][1]['activity_share_pct']);
        self::assertSame('100.00', $cohort['cells'][1]['repeat_retention_pct']);
        self::assertSame('partial', $cohort['cells'][3]['observation']);
        self::assertNull($cohort['cells'][3]['activity_share_pct']);
        self::assertSame('future', $cohort['cells'][4]['observation']);
        self::assertNull($cohort['cells'][4]['active']);
    }

    public function test_recorded_milestone_does_not_invent_a_proven_first_or_a_delivery_from_dispatch(): void
    {
        $report = $this->report();
        $facts = $this->facts();
        $facts['eligible_offer'] = ['state' => 'observed', 'occurred_at' => '2026-08-01T10:01:00Z', 'recorded_at' => '2026-08-01T10:02:00Z', 'first_proven' => false, 'coverage_complete' => false];
        $facts['complete_dispatch'] = ['state' => 'observed', 'occurred_at' => '2026-08-01T10:03:00Z', 'recorded_at' => '2026-08-01T10:04:00Z', 'first_proven' => true, 'coverage_complete' => true];
        $report->merchant('businesses', $this->row(1), $facts, [], true);
        $out = $report->result()['activation']['businesses']['milestones'];
        self::assertSame(1, $out['eligible_offer']['observed']);
        self::assertSame(0, $out['eligible_offer']['proven_first']);
        self::assertSame(0, $out['eligible_offer']['latency']['sample_count']);
        self::assertSame(180, $out['complete_dispatch']['latency']['p50_seconds']);
        self::assertSame(0, $out['complete_delivery']['observed']);
    }

    public function test_late_backdated_and_equal_cutoff_observations_cannot_rewrite_knowledge(): void
    {
        $report = $this->report();
        $facts = $this->facts();
        $facts['funded_purchase'] = ['state' => 'observed', 'occurred_at' => '2026-08-01T10:01:00Z', 'recorded_at' => '2026-11-19T00:00:00Z', 'first_proven' => true, 'coverage_complete' => true];
        $report->merchant('businesses', $this->row(1), $facts, [], true);
        self::assertSame(1, $report->result()['activation']['businesses']['milestones']['funded_purchase']['unknown']);
    }

    public function test_workspace_population_never_counts_global_vendor_once_or_leaks_tenant_sections(): void
    {
        $report = $this->report(true);
        $report->merchant('workspaces', $this->row(1, 3), $this->facts(), [], true);
        $out = $report->result();
        self::assertSame(1, $out['workspaces']['count']);
        self::assertFalse($out['businesses']['applicable']);
        self::assertNull($out['businesses']['count']);
        self::assertNull($out['activation']['businesses']['population']);
        self::assertSame([], $out['activation']['businesses']['milestones']);
        self::assertSame([], $out['billing_recovery']['episodes']);
        self::assertSame([], $out['coverage']['sources']);
    }

    public function test_trusted_test_is_excluded_but_unknown_provenance_is_not_a_genuine_zero(): void
    {
        $report = $this->report();
        $test = $this->row(1);
        $test['is_test'] = true;
        $report->merchant('businesses', $test, $this->facts(), [], true);
        $unknown = $this->row(2);
        $unknown['provenance_known'] = false;
        $report->merchant('businesses', $unknown, $this->facts(), [], true);
        $report->merchant('businesses', $this->row(3), $this->facts(), ['2026-08'], true);
        $out = $report->result();
        self::assertSame(1, $out['businesses']['count']);
        self::assertSame(1, $out['coverage']['test_excluded']);
        self::assertSame(1, $out['coverage']['unknown_provenance']);
        self::assertNull($out['commercial_retention']['businesses']['cohorts'][0]['cells'][0]['activity_share_pct']);
    }

    public function test_no_charge_resolution_does_not_become_cash_recovery_and_service_is_independent(): void
    {
        $report = $this->report();
        $row = $this->row(1) + ['episode_id' => 'one', 'kind' => 'renewal_gap', 'positive_capture_proven' => false,
            'payment_recovery' => ['observed' => true, 'occurred_at' => '2026-08-02T00:00:00Z', 'recorded_at' => '2026-08-02T00:00:00Z'],
            'service_recovery' => ['observed' => true, 'occurred_at' => '2026-08-02T00:00:00Z', 'recorded_at' => '2026-08-02T00:00:00Z'], 'exit_kind' => 'resolved_no_charge'];
        $report->episode($row);
        $out = $report->result()['billing_recovery']['episodes']['renewal_gap'];
        self::assertSame(0, $out['payment_recovered']);
        self::assertSame(1, $out['service_restored']);
        self::assertSame(1, $out['resolved_without_capture']);
        self::assertSame(1, $out['terminal']);
    }

    public function test_unknown_physical_timing_does_not_suppress_complete_commercial_activity(): void
    {
        $report = $this->report();
        $report->coverage('commerce', ['complete' => false, 'activity_complete' => true, 'unknown_time' => 1]);
        $report->merchant('businesses', $this->row(1), $this->facts(), ['2026-08'], true);
        $out = $report->result();
        self::assertFalse($out['coverage']['complete']);
        self::assertSame('100.00', $out['commercial_retention']['businesses']['cohorts'][0]['cells'][0]['activity_share_pct']);
    }
}
