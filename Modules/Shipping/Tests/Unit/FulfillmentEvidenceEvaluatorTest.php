<?php

declare(strict_types=1);

namespace Modules\Shipping\Tests\Unit;

use Carbon\CarbonImmutable;
use Modules\Shipping\App\DTOs\FulfillmentAssessment;
use Modules\Shipping\App\Services\FulfillmentEvidenceEvaluator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FulfillmentEvidenceEvaluatorTest extends TestCase
{
    private array $snapshot;

    private array $manifest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->snapshot = ['tenant_id' => 1, 'order_id' => 9, 'vendor_id' => 3, 'ordered_at' => '2026-11-18 07:00:00',
            'items' => [['id' => 21, 'vendor_id' => 3, 'quantity' => 3, 'refunded_quantity' => 1, 'required_quantity' => 2]],
            'parcels' => [['id' => 31, 'vendor_id' => 3, 'voided_at' => null], ['id' => 32, 'vendor_id' => 3, 'voided_at' => null]],
            'allocations' => [['shipment_id' => 31, 'order_item_id' => 21, 'quantity' => 1], ['shipment_id' => 32, 'order_item_id' => 21, 'quantity' => 1]]];
        $this->manifest = ['id' => 41, 'tenant_id' => 1, 'order_id' => 9, 'status' => 2, 'revision' => 4,
            'sealed_revision' => 4, 'sealed_snapshot' => $this->snapshot, 'sealed_fingerprint' => str_repeat('a', 64)];
    }

    private function observation(int $id, int $parcel, int $status, string $time = '2026-11-18 10:00:00', bool $test = false, int $source = 1): array
    {
        return ['id' => $id, 'tenant_id' => 1, 'order_id' => 9, 'shipment_id' => $parcel,
            'status' => $status, 'source' => $source, 'occurred_at' => $time, 'is_test' => $test,
            'payload_hash' => str_repeat('b', 64), 'actor_type' => null, 'actor_id' => null];
    }

    private function assess(array $evidence = []): FulfillmentAssessment
    {
        return (new FulfillmentEvidenceEvaluator)->assess($this->snapshot, $this->manifest, $evidence,
            CarbonImmutable::parse('2026-11-18 12:00:00', 'UTC'));
    }

    public function test_a_seal_without_evidence_proves_packing_only(): void
    {
        $result = $this->assess();
        self::assertTrue($result->packingComplete);
        self::assertFalse($result->allDispatched);
        self::assertFalse($result->allDelivered);
        self::assertNull($result->dispatchedAt);
        self::assertSame([], $result->blockers);
        self::assertCount(2, $result->parcels);
    }

    public function test_partial_dispatch_and_delivery_never_complete_the_whole_order(): void
    {
        $result = $this->assess([$this->observation(1, 31, 6)]);
        self::assertFalse($result->allDispatched);
        self::assertFalse($result->allDelivered);
        self::assertTrue($result->parcels[0]['delivered']);
        self::assertFalse($result->parcels[1]['dispatched']);
    }

    public function test_dispatch_requires_every_unit_and_uses_last_parcel_actual_dispatch_time(): void
    {
        $result = $this->assess([$this->observation(1, 31, 4, '2026-11-18 09:00:00'),
            $this->observation(2, 32, 4, '2026-11-18 10:00:00')]);
        self::assertTrue($result->allDispatched);
        self::assertFalse($result->allDelivered);
        self::assertSame('2026-11-18 10:00:00', $result->dispatchedAt?->toDateTimeString());
    }

    public function test_delivery_first_proves_physical_outcome_without_inventing_dispatch_time(): void
    {
        $result = $this->assess([$this->observation(1, 31, 6, '2026-11-18T11:00:00+02:00'),
            $this->observation(2, 32, 6, '2026-11-18T10:00:00Z')]);
        self::assertTrue($result->allDispatched);
        self::assertTrue($result->allDelivered);
        self::assertNull($result->dispatchedAt);
        self::assertSame('2026-11-18 10:00:00', $result->deliveredAt?->toDateTimeString());
    }

    public function test_late_receipt_with_coherent_actual_time_can_fill_known_dispatch(): void
    {
        $rows = [$this->observation(1, 31, 6), $this->observation(2, 32, 6),
            $this->observation(3, 31, 4, '2026-11-18 08:00:00'), $this->observation(4, 32, 4, '2026-11-18 09:00:00')];
        $result = $this->assess($rows);
        self::assertTrue($result->allDelivered);
        self::assertSame('2026-11-18 09:00:00', $result->dispatchedAt?->toDateTimeString());
        self::assertSame($result->proofHash, $this->assess(array_reverse($rows))->proofHash);
        self::assertSame(json_encode($result->parcels, JSON_THROW_ON_ERROR),
            json_encode($this->assess(array_reverse($rows))->parcels, JSON_THROW_ON_ERROR));
    }

    #[DataProvider('contradictions')]
    public function test_contradictory_physical_chronology_needs_review(int $earlierStatus, int $laterStatus): void
    {
        $result = $this->assess([$this->observation(1, 31, $earlierStatus, '2026-11-18 11:00:00'),
            $this->observation(2, 31, $laterStatus, '2026-11-18 10:00:00'), $this->observation(3, 32, 6)]);
        self::assertSame(['contradictory_evidence'], $result->blockers);
        self::assertTrue($result->packingComplete);
        self::assertFalse($result->allDelivered);
        self::assertFalse($result->allDispatched);
    }

    public static function contradictions(): array
    {
        return [[4, 5], [4, 6], [5, 6], [6, 7]];
    }

    public function test_return_after_delivery_does_not_erase_retained_delivery(): void
    {
        $result = $this->assess([$this->observation(1, 31, 6), $this->observation(2, 32, 6),
            $this->observation(3, 31, 7, '2026-11-18 11:00:00')]);
        self::assertTrue($result->allDelivered);
        self::assertSame('2026-11-18 10:00:00', $result->deliveredAt?->toDateTimeString());
    }

    public function test_return_without_delivery_and_editable_delivered_status_do_not_prove_delivery(): void
    {
        $this->snapshot['parcels'][1]['status'] = 6;
        $result = $this->assess([$this->observation(1, 31, 7)]);
        self::assertFalse($result->allDelivered);
        self::assertFalse($result->allDispatched);
        self::assertFalse($result->parcels[1]['dispatched']);
    }

    #[DataProvider('untrustedSources')]
    public function test_vendor_and_legacy_claims_do_not_prove_a_physical_outcome(int $source): void
    {
        $result = $this->assess([$this->observation(1, 31, 6, source: $source), $this->observation(2, 32, 6, source: $source)]);
        self::assertTrue($result->packingComplete);
        self::assertFalse($result->allDispatched);
        self::assertFalse($result->allDelivered);
    }

    public static function untrustedSources(): array
    {
        return [[3], [4]];
    }

    public function test_store_confirmation_requires_a_real_store_actor_and_supported_action(): void
    {
        $first = $this->observation(1, 31, 6, source: 2);
        $second = $this->observation(2, 32, 6, source: 2);
        self::assertSame(['invalid_store_confirmation'], $this->assess([$first, $second])->blockers);
        $first['actor_type'] = $second['actor_type'] = 2;
        $first['actor_id'] = $second['actor_id'] = 7;
        $first['explanation'] = $second['explanation'] = 'Store operator checked the physical delivery evidence.';
        self::assertTrue($this->assess([$first, $second])->allDelivered);
        $second['status'] = 5;
        self::assertSame(['invalid_store_confirmation'], $this->assess([$first, $second])->blockers);
    }

    public function test_test_observations_remain_marked_and_cannot_fill_missing_live_coverage(): void
    {
        $test = [$this->observation(1, 31, 6, test: true), $this->observation(2, 32, 6, test: true)];
        self::assertTrue($this->assess($test)->allDelivered);
        self::assertTrue($this->assess($test)->isTest);
        $result = $this->assess([...$test, $this->observation(3, 31, 4)]);
        self::assertFalse($result->allDispatched);
        self::assertFalse($result->allDelivered);
        self::assertFalse($result->isTest);
        self::assertSame([3], $result->parcels[0]['evidence_ids']);
    }

    public function test_complete_live_evidence_supersedes_test_demonstrations(): void
    {
        $result = $this->assess([$this->observation(1, 31, 6, test: true), $this->observation(2, 32, 6, test: true),
            $this->observation(3, 31, 6), $this->observation(4, 32, 6)]);
        self::assertTrue($result->allDelivered);
        self::assertFalse($result->isTest);
        self::assertSame([3], $result->parcels[0]['evidence_ids']);
    }

    #[DataProvider('badTimes')]
    public function test_missing_relative_invalid_calendar_and_future_times_do_not_qualify(mixed $time): void
    {
        $row = $this->observation(1, 31, 6);
        $row['occurred_at'] = $time;
        self::assertSame(['invalid_evidence_time'], $this->assess([$row])->blockers);
    }

    public static function badTimes(): array
    {
        return [[null], ['now'], ['2026-11-18'], ['2026-02-30 10:00:00'], ['2026-11-18 12:00:01'], ['2026-11-18 06:59:59']];
    }

    public function test_carrier_observations_cannot_masquerade_as_human_decisions(): void
    {
        $row = $this->observation(1, 31, 6);
        $row['actor_type'] = 2;
        $row['actor_id'] = 7;
        self::assertSame(['invalid_carrier_attribution'], $this->assess([$row])->blockers);
    }

    public function test_a_store_actor_without_a_reason_does_not_prove_manual_fulfillment(): void
    {
        $row = $this->observation(1, 31, 6, source: 2);
        $row['actor_type'] = 2;
        $row['actor_id'] = 7;
        self::assertSame(['invalid_store_confirmation'], $this->assess([$row])->blockers);
    }

    #[DataProvider('badAllocations')]
    public function test_invalid_or_incomplete_unit_coverage_blocks_assessment(array $rows): void
    {
        $this->snapshot['allocations'] = $rows;
        self::assertFalse($this->assess()->packingComplete);
        self::assertSame(['allocation_incomplete'], $this->assess()->blockers);
    }

    public static function badAllocations(): array
    {
        $row = ['shipment_id' => 31, 'order_item_id' => 21, 'quantity' => 1];

        return [[[]], [[$row]], [[$row, $row]], [[array_replace($row, ['quantity' => 0])]],
            [[array_replace($row, ['quantity' => 1.5])]], [[array_replace($row, ['quantity' => 3])]],
            [[array_replace($row, ['order_item_id' => 99])]], [[array_replace($row, ['shipment_id' => 99])]]];
    }

    public function test_exact_purchased_quantity_is_not_used_after_a_settled_unit_refund(): void
    {
        self::assertTrue($this->assess()->packingComplete);
        $this->snapshot['allocations'][1]['quantity'] = 2;
        self::assertSame(['allocation_incomplete'], $this->assess()->blockers);
    }

    public function test_changed_refund_quantity_cannot_reuse_an_old_seal(): void
    {
        $this->snapshot['items'][0]['refunded_quantity'] = 0;
        $this->snapshot['items'][0]['required_quantity'] = 3;
        $this->snapshot['allocations'][1]['quantity'] = 2;
        self::assertSame(['packing_changed'], $this->assess()->blockers);
    }

    public function test_zero_remaining_units_or_zero_parcels_never_means_delivered(): void
    {
        $this->snapshot['items'][0]['refunded_quantity'] = 3;
        $this->snapshot['items'][0]['required_quantity'] = 0;
        $this->snapshot['allocations'] = [];
        self::assertFalse($this->assess()->packingComplete);
        $this->snapshot['parcels'] = [];
        self::assertFalse($this->assess()->allDelivered);
    }

    public function test_only_current_sealed_revision_can_be_assessed(): void
    {
        $this->manifest['revision'] = 5;
        self::assertSame(['packing_not_sealed'], $this->assess()->blockers);
        $this->manifest['revision'] = 4;
        $this->manifest['status'] = 1;
        self::assertSame(['packing_not_sealed'], $this->assess()->blockers);
    }

    public function test_foreign_tenant_order_parcel_or_seller_never_qualifies(): void
    {
        foreach (['tenant_id', 'order_id', 'shipment_id'] as $field) {
            $row = $this->observation(1, 31, 6);
            $row[$field] = 99;
            self::assertSame(['ownership_mismatch'], $this->assess([$row])->blockers);
        }
        $this->snapshot['parcels'][0]['vendor_id'] = 99;
        self::assertSame(['ownership_mismatch'], $this->assess()->blockers);
    }

    public function test_store_owned_orders_and_voided_unused_parcels_are_supported(): void
    {
        $this->snapshot['vendor_id'] = null;
        $this->snapshot['items'][0]['vendor_id'] = null;
        foreach ($this->snapshot['parcels'] as &$parcel) {
            $parcel['vendor_id'] = null;
        }
        $this->snapshot['parcels'][] = ['id' => 33, 'vendor_id' => null, 'voided_at' => '2026-11-18 08:00:00'];
        $this->manifest['sealed_snapshot'] = $this->snapshot;
        self::assertTrue($this->assess([$this->observation(1, 31, 6), $this->observation(2, 32, 6)])->allDelivered);
        self::assertSame(['voided_handoff'], $this->assess([$this->observation(3, 33, 4)])->blockers);
    }

    public function test_json_object_key_order_does_not_change_the_seal_or_proof(): void
    {
        $first = $this->assess();
        $this->snapshot = array_reverse($this->snapshot, true);
        $this->manifest['sealed_snapshot']['items'][0] = array_reverse($this->manifest['sealed_snapshot']['items'][0], true);
        self::assertSame($first->proofHash, $this->assess()->proofHash);
        self::assertTrue($this->assess()->packingComplete);
    }
}
