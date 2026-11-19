<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Unit;

use Carbon\CarbonImmutable;
use Modules\Order\App\Contracts\PhysicalTestProvenanceReadInterface;
use Modules\Payment\App\Contracts\CohortFundingReadInterface;
use Modules\Reports\App\Services\Generators\ShoppingFunnelGenerator;
use Modules\Storefront\App\Contracts\ShoppingFunnelReadInterface;
use Tests\TestCase;

final class ShoppingFunnelAggregationTest extends TestCase
{
    public function test_empty_admission_never_invents_a_view_or_changes_view_denominator(): void
    {
        $data = $this->aggregate([$this->journey(1), $this->journey(2, [])], $this->qualified());
        self::assertSame(['admitted' => 2, 'observed' => 1, 'mature' => 2, 'provisional' => 0], $data['population']);
        self::assertSame([1, 1, 1, 1, 1], array_column($data['stages'], 'journeys'));
        self::assertSame(['100.00', '100.00', '100.00', '100.00', '100.00'], array_column($data['stages'], 'rate_from_view'));
        self::assertSame(1, $data['coverage']['provenance_not_established_journeys']);
    }

    public function test_missing_prior_stages_remain_raw_diagnostics_even_when_purchase_is_paid(): void
    {
        $journey = $this->journey(1);
        array_shift($journey['events']);
        $data = $this->aggregate([$journey], $this->qualified());
        self::assertSame([0, 0, 0, 0, 0], array_column($data['stages'], 'journeys'));
        self::assertSame([0, 1, 1, 1, 1], array_column($data['stages'], 'raw_journeys'));
        self::assertSame([0, 1, 1, 1, 1], array_column($data['stages'], 'missing_prior_journeys'));
        self::assertSame([null, null, null, null, null], array_column($data['stages'], 'rate_from_view'));
    }

    public function test_later_view_does_not_retroactively_validate_an_earlier_checkout(): void
    {
        $events = [$this->event(1, 'checkout_submitted'), $this->event(2, 'product_viewed'),
            $this->event(3, 'item_added'), $this->event(4, 'purchase_placed')];
        $data = $this->aggregate([$this->journey(1, $events)], $this->qualified());
        self::assertSame([1, 1, 0, 0, 0], array_column($data['stages'], 'journeys'));
        self::assertSame([1, 1, 1, 1, 1], array_column($data['stages'], 'raw_journeys'));
    }

    public function test_withdrawal_stops_new_optional_paid_derivation_and_suppresses_final_rates(): void
    {
        $journey = $this->journey(1);
        $journey['collection_ends_at'] = '2026-11-10 10:02:30';
        $data = $this->aggregate([$journey]);
        self::assertSame([1, 1, 1, 0, 0], array_column($data['stages'], 'journeys'));
        self::assertSame(1, $data['coverage']['collection_ended_early_journeys']);
        self::assertSame('collection_ended_early', $data['coverage']['reason']);
        self::assertFalse($data['coverage']['complete']);
        self::assertSame([null, null, null, null, null], array_column($data['stages'], 'rate_from_view'));
    }

    public function test_future_withdrawal_preserves_earlier_cutoff_but_immature_window_has_no_final_rates(): void
    {
        $journey = $this->journey(1);
        $journey['admitted_at'] = $journey['observed_at'] = '2026-11-18 10:00:00';
        $journey['expires_at'] = '2026-11-19 10:00:00';
        $journey['collection_ends_at'] = '2026-11-19 01:00:00';
        foreach ($journey['events'] as &$event) {
            $event['occurred_at'] = $event['observed_at'] = str_replace('11-10', '11-18', $event['occurred_at']);
        }
        unset($event);
        $qualified = $this->qualified();
        $qualified['paid_at'] = '2026-11-18T11:00:00+00:00';
        $data = $this->aggregate([$journey], $qualified, null, null, '2026-11-18');
        self::assertSame(1, $data['population']['provisional']);
        self::assertSame(0, $data['coverage']['collection_ended_early_journeys']);
        self::assertSame(1, $data['stages'][4]['journeys']);
        self::assertSame([null, null, null, null, null], array_column($data['stages'], 'rate_from_view'));
    }

    public function test_exact_collection_boundary_is_exclusive_in_payment_read_port(): void
    {
        $reader = $this->mock(ShoppingFunnelReadInterface::class);
        $reader->shouldReceive('coverage')->andReturn($this->coverage());
        $reader->shouldReceive('chunk')->andReturn([$this->journey(1)]);
        $funding = $this->mock(CohortFundingReadInterface::class);
        $funding->shouldReceive('forPurchase')->once()->withArgs(fn ($tenant, $invoice, $order, $cutoff) => $tenant === 7 && $invoice === 91 && $order === null && $cutoff->format('Y-m-d H:i:s.u') === '2026-11-11 09:59:59.999999')
            ->andReturn($this->qualified());
        $physical = $this->mock(PhysicalTestProvenanceReadInterface::class);
        $physical->shouldReceive('forOrders')->once()->withArgs(fn ($tenant, $ids, $cutoff) => $tenant === 7 && $ids === [500] && $cutoff->format('Y-m-d H:i:s.u') === '2026-11-11 10:00:00.000000')->andReturn([]);
        (new ShoppingFunnelGenerator($reader, $funding, $physical))->generateAt(7, null, '2026-11-10', '2026-11-17', '2026-11-19 00:00:00');
    }

    public function test_canonical_test_capture_excludes_all_journey_counts_without_trusting_false_markers(): void
    {
        $data = $this->aggregate([$this->journey(1)], ['state' => 'test', 'paid_at' => null]);
        self::assertSame(1, $data['coverage']['test_excluded_journeys']);
        self::assertSame(0, $data['population']['admitted']);
        self::assertSame([0, 0, 0, 0, 0], array_column($data['stages'], 'raw_journeys'));
        $viewOnly = $this->aggregate([$this->journey(1, [$this->event(1, 'product_viewed')])]);
        self::assertSame(1, $viewOnly['coverage']['provenance_not_established_journeys']);
        self::assertSame(0, $viewOnly['coverage']['test_excluded_journeys']);
    }

    public function test_unknown_funding_withholds_rates_instead_of_implying_zero_conversion(): void
    {
        $data = $this->aggregate([$this->journey(1)], ['state' => 'unknown_provenance', 'paid_at' => null]);
        self::assertSame(1, $data['coverage']['unknown_linkage_journeys']);
        self::assertSame('unknown_linkage', $data['coverage']['reason']);
        self::assertFalse($data['coverage']['complete']);
        self::assertNull($data['stages'][4]['rate_from_view']);
    }

    public function test_vendor_cannot_inherit_another_sellers_funded_invoice_child(): void
    {
        $journey = $this->journey(1);
        foreach ($journey['events'] as &$event) {
            $event['vendor_ids'] = [12];
            $event['child_orders'] = [['order_id' => 500, 'vendor_id' => 12]];
        }
        unset($event);
        $funded = $this->qualified();
        $funded['settled_order_ids'] = [999];
        $data = $this->aggregate([$journey], $funded, null, 12);
        self::assertSame(1, $data['stages'][3]['journeys']);
        self::assertSame(0, $data['stages'][4]['journeys']);
        self::assertArrayNotHasKey('acquisition', $data);
    }

    public function test_retention_and_rollout_gaps_are_unavailable_coverage_not_measured_zero(): void
    {
        $coverage = $this->coverage();
        $coverage['rollout_at'] = null;
        $data = $this->aggregate([], null, $coverage);
        self::assertFalse($data['coverage']['complete']);
        self::assertSame('not_started', $data['coverage']['reason']);
        self::assertSame(8, $data['coverage']['before_collection_days']);
        $coverage['rollout_at'] = '2026-01-01 00:00:00';
        $coverage['retained_from'] = '2026-11-12 00:00:00';
        $data = $this->aggregate([], null, $coverage);
        self::assertSame('outside_retention', $data['coverage']['reason']);
        self::assertSame(2, $data['coverage']['expired_entry_days']);
    }

    public function test_current_disabled_flag_does_not_erase_historical_admitted_facts(): void
    {
        $coverage = $this->coverage();
        $coverage['collection_enabled'] = false;
        $data = $this->aggregate([$this->journey(1, [$this->event(1, 'product_viewed')])], null, $coverage);
        self::assertSame(1, $data['stages'][0]['journeys']);
        self::assertTrue($data['coverage']['complete']);
        self::assertFalse($data['coverage']['collection_enabled']);
    }

    public function test_placement_cannot_borrow_a_submission_from_another_cart(): void
    {
        $journey = $this->journey(1);
        $journey['events'][3]['cart_id'] = 72;
        $data = $this->aggregate([$journey], $this->qualified());
        self::assertSame([1, 1, 1, 0, 0], array_column($data['stages'], 'journeys'));
        self::assertSame(1, $data['coverage']['unknown_linkage_journeys']);
        self::assertSame(1, $data['stages'][4]['raw_journeys']);
    }

    public function test_checkout_for_a_different_cart_has_no_ordered_added_predecessor(): void
    {
        $journey = $this->journey(1);
        $journey['events'][2]['cart_id'] = $journey['events'][3]['cart_id'] = 72;
        $data = $this->aggregate([$journey], $this->qualified());
        self::assertSame([1, 1, 0, 0, 0], array_column($data['stages'], 'journeys'));
        self::assertSame([1, 1, 1, 1, 1], array_column($data['stages'], 'raw_journeys'));
    }

    public function test_event_cap_is_an_exclusive_collection_boundary_and_never_abandonment(): void
    {
        $journey = $this->journey(1);
        $journey['event_limit_reached'] = true;
        $journey['event_limit_reached_at'] = '2026-11-10 10:02:30';
        $data = $this->aggregate([$journey]);
        self::assertSame([1, 1, 1, 0, 0], array_column($data['stages'], 'journeys'));
        self::assertSame(1, $data['coverage']['event_limited_journeys']);
        self::assertSame('event_limit_reached', $data['coverage']['reason']);
        self::assertFalse($data['coverage']['complete']);
        self::assertArrayNotHasKey('abandoned', $data);
    }

    private function aggregate(array $journeys, ?array $funded = null, ?array $coverage = null, ?int $vendor = null, string $to = '2026-11-17', array $physicalIds = []): array
    {
        $reader = $this->mock(ShoppingFunnelReadInterface::class);
        $reader->shouldReceive('coverage')->andReturn($coverage ?? $this->coverage());
        $reader->shouldReceive('chunk')->once()->andReturn($journeys);
        $funding = $this->mock(CohortFundingReadInterface::class);
        $funded === null ? $funding->shouldNotReceive('forPurchase') : $funding->shouldReceive('forPurchase')->andReturn($funded);

        $physical = $this->mock(PhysicalTestProvenanceReadInterface::class);
        $physical->shouldReceive('forOrders')->andReturn($physicalIds);

        return (new ShoppingFunnelGenerator($reader, $funding, $physical))->generateAt(7, $vendor, '2026-11-10', $to, '2026-11-19 00:00:00');
    }

    private function journey(int $id, ?array $events = null): array
    {
        return ['id' => $id, 'tenant_id' => 7, 'admitted_at' => '2026-11-10 10:00:00', 'observed_at' => '2026-11-10 10:00:00',
            'expires_at' => '2026-11-11 10:00:00', 'collection_ends_at' => '2026-11-11 10:00:00', 'is_test' => false,
            'events' => $events ?? [$this->event(1, 'product_viewed'), $this->event(2, 'item_added'), $this->event(3, 'checkout_submitted'), $this->event(4, 'purchase_placed')]];
    }

    private function event(int $sequence, string $kind): array
    {
        $at = CarbonImmutable::parse('2026-11-10T10:00:00Z')->addMinutes($sequence - 1)->format('Y-m-d H:i:s');

        return ['id' => $sequence, 'kind' => $kind, 'sequence' => $sequence, 'occurred_at' => $at, 'observed_at' => $at,
            'cart_id' => $kind === 'product_viewed' ? null : 71, 'submission_receipt_id' => $kind === 'purchase_placed' ? 3 : null,
            'vendor_ids' => [null], 'invoice_id' => $kind === 'purchase_placed' ? 91 : null, 'child_orders' => [['order_id' => 500, 'vendor_id' => null]], 'is_test' => false];
    }

    private function qualified(): array
    {
        return ['state' => 'qualified', 'paid_at' => '2026-11-10T11:00:00+00:00', 'settled_order_ids' => [500]];
    }

    private function coverage(): array
    {
        return ['rollout_at' => '2026-11-01 00:00:00', 'retained_from' => '2026-05-01 00:00:00', 'retention_days' => 180, 'collection_enabled' => true];
    }
}
