<?php

declare(strict_types=1);

namespace Modules\Shipping\Tests\Unit;

use Carbon\CarbonImmutable;
use Modules\Order\App\DTOs\PhysicalFulfillmentData;
use Modules\Shipping\App\Services\FulfillmentEvidenceEvaluator;
use Modules\Shipping\App\Services\HistoricalDispatchEvaluator;
use PHPUnit\Framework\TestCase;

final class HistoricalDispatchEvaluatorTest extends TestCase
{
    private array $order;

    private array $history;

    protected function setUp(): void
    {
        parent::setUp();
        $items = PhysicalFulfillmentData::normalizeItems([['id' => 21, 'vendor_id' => 3, 'quantity' => 2, 'refunded_quantity' => 0, 'required_quantity' => 2]]);
        $snapshot = ['tenant_id' => 1, 'order_id' => 9, 'vendor_id' => 3, 'items' => $items,
            'parcels' => [['id' => 31, 'vendor_id' => 3, 'voided_at' => null], ['id' => 32, 'vendor_id' => 3, 'voided_at' => null]],
            'allocations' => [['shipment_id' => 31, 'order_item_id' => 21, 'quantity' => 1], ['shipment_id' => 32, 'order_item_id' => 21, 'quantity' => 1]]];
        $this->order = ['tenant_id' => 1, 'order_id' => 9, 'vendor_id' => 3, 'ordered_at' => '2026-11-10 07:00:00',
            'placement_recorded_at' => '2026-11-10 07:00:00', 'placement_proven' => true, 'lifecycle_complete' => true, 'lifecycle_status' => 'shipped',
            'receipts' => [['id' => 1, 'target_status' => 'shipped', 'manifest_reference' => 41, 'manifest_revision' => 4,
                'proof_hash' => str_repeat('a', 64), 'items_hash' => hash('sha256', json_encode($items, JSON_THROW_ON_ERROR)),
                'quantity_snapshot' => $items, 'event_snapshot' => ['tenant_id' => 1, 'order_id' => 9, 'status' => 'shipped'],
                'is_test' => false, 'occurred_at' => null, 'recorded_at' => '2026-11-10 12:00:00']]];
        $this->history = ['complete' => true, 'events' => [['id' => 1, 'tenant_id' => 1, 'order_id' => 9, 'manifest_id' => 41, 'action' => 2,
            'result_revision' => 4, 'snapshot' => $snapshot, 'recorded_at' => '2026-11-10 08:00:00']],
            'evidence' => [$this->evidence(1, 31, '2026-11-10 09:00:00'), $this->evidence(2, 32, '2026-11-10 10:00:00')]];
    }

    public function test_refinement_uses_frozen_seal_despite_later_reopening_and_partial_refund_snapshots(): void
    {
        $reopen = $this->history['events'][0];
        $reopen['id'] = 2;
        $reopen['action'] = 3;
        $reopen['result_revision'] = 5;
        $reopen['recorded_at'] = '2026-11-11 11:00:00';
        $reopen['snapshot']['items'][0]['refunded_quantity'] = 1;
        $reopen['snapshot']['items'][0]['required_quantity'] = 1;
        $reopen['snapshot']['parcels'] = [];
        $this->history['events'][] = $reopen;
        $result = $this->evaluate();
        self::assertSame('whole', $result['state']);
        self::assertSame('refined', $result['timing_source']);
        self::assertSame('2026-11-10T10:00:00+00:00', $result['occurred_at']);
        self::assertSame('2026-11-10T09:00:00+00:00', $result['first_handoff_at']);
    }

    public function test_later_backdated_proof_is_not_visible_at_earlier_or_equal_knowledge_cutoff(): void
    {
        $this->history['evidence'][1]['recorded_at'] = '2026-11-12 00:00:00';
        self::assertNull($this->evaluate('2026-11-12 00:00:00')['occurred_at']);
        self::assertSame('2026-11-10T10:00:00+00:00', $this->evaluate('2026-11-12 00:00:01')['occurred_at']);
    }

    public function test_delivery_only_evidence_never_manufactures_a_dispatch_time(): void
    {
        foreach ($this->history['evidence'] as &$row) {
            $row['status'] = 6;
        }
        $result = $this->evaluate();
        self::assertSame('whole', $result['state']);
        self::assertNull($result['occurred_at']);
        self::assertNull($result['first_handoff_at']);
        self::assertSame('present', $result['handoff_state']);
    }

    public function test_original_parcel_coverage_cannot_be_replaced_or_filled_by_test_evidence(): void
    {
        $this->history['evidence'][1]['is_test'] = true;
        self::assertNull($this->evaluate()['occurred_at']);
        $this->history['evidence'][1]['is_test'] = false;
        $this->history['events'][0]['snapshot']['allocations'][1]['quantity'] = 2;
        self::assertNull($this->evaluate()['occurred_at']);
    }

    public function test_missing_ambiguous_or_wrong_owner_seal_stays_unknown_time(): void
    {
        $original = $this->history;
        $this->history['events'] = [];
        self::assertNull($this->evaluate()['occurred_at']);
        $this->history = $original;
        $this->history['events'][] = $this->history['events'][0];
        self::assertNull($this->evaluate()['occurred_at']);
        $this->history = $original;
        $this->history['events'][0]['snapshot']['vendor_id'] = 4;
        self::assertNull($this->evaluate()['occurred_at']);
    }

    public function test_dispatch_after_original_decision_cannot_refine_it_but_later_delivery_is_allowed(): void
    {
        $this->history['evidence'][1]['occurred_at'] = '2026-11-10 13:00:00';
        self::assertNull($this->evaluate()['occurred_at']);
        $this->history['evidence'][1]['occurred_at'] = '2026-11-10 10:00:00';
        $delivery = $this->evidence(3, 32, '2026-11-11 10:00:00');
        $delivery['status'] = 6;
        $delivery['recorded_at'] = '2026-11-11 11:00:00';
        $this->history['evidence'][] = $delivery;
        self::assertSame('refined', $this->evaluate()['timing_source']);
    }

    public function test_frozen_receipt_clock_remains_authoritative_without_inventing_first_handoff(): void
    {
        $this->order['receipts'][0]['occurred_at'] = '2026-11-10 10:00:00';
        $this->history['events'] = [];
        $this->history['evidence'] = [];
        $result = $this->evaluate();
        self::assertSame('receipt', $result['timing_source']);
        self::assertSame('2026-11-10T10:00:00+00:00', $result['occurred_at']);
        self::assertNull($result['first_handoff_at']);
    }

    public function test_partial_handoff_does_not_make_a_whole_order_dispatch(): void
    {
        $this->order['receipts'] = [];
        $this->order['lifecycle_status'] = 'processing';
        array_pop($this->history['evidence']);
        $result = $this->evaluate();
        self::assertSame('incomplete', $result['state']);
        self::assertSame('present', $result['handoff_state']);
        self::assertNull($result['occurred_at']);
    }

    public function test_no_receipt_alone_does_not_prove_no_handoff_but_guarded_cancellation_can(): void
    {
        $this->order['receipts'] = [];
        $this->order['lifecycle_status'] = 'cancelled';
        $this->history['evidence'] = [];
        self::assertSame('unknown', $this->evaluate()['handoff_state']);
        $this->order['cancellation_checks'] = [['occurred_at' => '2026-11-10 11:00:00', 'recorded_at' => '2026-11-10 11:00:00',
            'sequence' => 1, 'handoff_checked_none' => true]];
        self::assertSame('none', $this->evaluate()['handoff_state']);
        $this->history['evidence'][] = $this->evidence(1, 31, '2026-11-10 09:00:00');
        self::assertSame('present', $this->evaluate()['handoff_state']);
    }

    public function test_forged_attribution_and_source_overflow_cannot_establish_clean_coverage(): void
    {
        $this->history['evidence'][0]['actor_type'] = 1;
        self::assertFalse($this->evaluate()['coverage_complete']);
        self::assertNull($this->evaluate()['occurred_at']);
        $this->history['evidence'][0]['actor_type'] = null;
        $this->history['complete'] = false;
        self::assertNull($this->evaluate()['occurred_at']);
    }

    public function test_future_physical_time_at_its_own_recording_is_not_trusted(): void
    {
        $this->history['evidence'][1]['recorded_at'] = '2026-11-10 09:30:00';
        $result = $this->evaluate();
        self::assertFalse($result['coverage_complete']);
        // The core source evaluator does not check observation time; the historical
        // policy must reject this input before it can refine a whole-order clock.
        self::assertNull($result['occurred_at']);
    }

    public function test_contradictory_parcel_chronology_invalidates_handoff_coverage(): void
    {
        $delivery = $this->evidence(3, 31, '2026-11-10 08:30:00');
        $delivery['status'] = 6;
        $this->history['evidence'][] = $delivery;
        $result = $this->evaluate();
        self::assertFalse($result['coverage_complete']);
        self::assertSame('unknown', $result['handoff_state']);
        self::assertNull($result['first_handoff_at']);
        self::assertNull($result['occurred_at']);
    }

    public function test_first_party_orders_use_the_same_frozen_physical_rules(): void
    {
        $this->order['vendor_id'] = null;
        $this->order['receipts'][0]['quantity_snapshot'][0]['vendor_id'] = null;
        $this->order['receipts'][0]['quantity_snapshot'] = PhysicalFulfillmentData::normalizeItems($this->order['receipts'][0]['quantity_snapshot']);
        $this->order['receipts'][0]['items_hash'] = hash('sha256', json_encode($this->order['receipts'][0]['quantity_snapshot'], JSON_THROW_ON_ERROR));
        $this->history['events'][0]['snapshot']['vendor_id'] = null;
        $this->history['events'][0]['snapshot']['items'][0]['vendor_id'] = null;
        foreach ($this->history['events'][0]['snapshot']['parcels'] as &$parcel) {
            $parcel['vendor_id'] = null;
        }
        self::assertSame('refined', $this->evaluate()['timing_source']);
        self::assertSame('2026-11-10T10:00:00+00:00', $this->evaluate()['occurred_at']);
    }

    private function evidence(int $id, int $parcel, string $time): array
    {
        return ['id' => $id, 'tenant_id' => 1, 'order_id' => 9, 'shipment_id' => $parcel, 'status' => 4, 'source' => 1, 'is_test' => false,
            'payload_hash' => str_repeat('b', 64), 'actor_type' => null, 'actor_id' => null, 'explanation' => null,
            'occurred_at' => $time, 'recorded_at' => '2026-11-10 11:00:00'];
    }

    private function evaluate(string $asOf = '2026-11-13 00:00:00'): array
    {
        return (new HistoricalDispatchEvaluator(new FulfillmentEvidenceEvaluator))->evaluate($this->order, $this->history,
            CarbonImmutable::parse($asOf, 'UTC'));
    }
}
