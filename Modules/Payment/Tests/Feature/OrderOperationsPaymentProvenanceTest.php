<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\OrderOperationsPaymentProvenanceReadInterface;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

final class OrderOperationsPaymentProvenanceTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    private Tenant $tenant;

    private User $buyer;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();
        $placementTime = CarbonImmutable::parse('2026-11-19 10:00:00', 'UTC');
        $this->travelTo($placementTime);

        // RefreshDatabase runs migrations before the fixture freezes the clock.
        DB::table('order_operations_payment_rollout')->where('id', 1)->update([
            'recorded_at' => $placementTime->subSecond()->format('Y-m-d H:i:s.u'),
        ]);

        $this->tenant = $this->tenantInContext();
        $this->buyer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->currency = Currency::factory()->create();
    }

    public function test_unpaid_and_partial_capture_do_not_require_complete_settlement(): void
    {
        $order = $this->order();
        $this->assertSame('no_capture', $this->read($order)['state']);
        $this->payment($order, ['amount' => '1.00']);
        $this->assertSame('live', $this->read($order)['state']);
        $this->assertNull($order->fresh()->settlement_completed_at);
    }

    public function test_failed_test_attempt_does_not_contaminate_a_separate_real_capture(): void
    {
        $order = $this->order();
        $this->payment($order, ['status' => PaymentStatus::FAILED, 'paid_at' => null, 'metadata' => ['is_test' => true]]);
        $this->assertSame('no_capture', $this->read($order)['state']);
        $this->payment($order);
        $this->assertSame('live', $this->read($order)['state']);
        $this->payment($order, ['amount' => '1.00', 'metadata' => ['is_test' => true]]);
        $this->assertTrue($this->read($order)['is_test']);
    }

    public function test_exclusive_cutoff_and_future_group_change_do_not_rewrite_history(): void
    {
        $order = $this->order();
        $this->travel(1)->seconds();
        $payment = $this->payment($order);
        $cutoff = CarbonImmutable::now('UTC');
        $this->assertSame('no_capture', $this->read($order, $cutoff)['state']);
        $earlier = $cutoff->addSecond();
        $this->assertSame('live', $this->read($order, $earlier)['state']);
        $this->travel(2)->seconds();
        $other = $this->order();
        $payment->forceFill(['order_id' => $other->id])->save();
        $this->assertSame('live', $this->read($order, $earlier)['state']);
        $this->assertSame('unknown', $this->read($order)['state']);
        $this->assertSame('unknown', $this->read($other)['state']);
    }

    public function test_refund_and_payment_deletion_preserve_original_test_capture(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, ['metadata' => ['is_test' => true]]);
        $this->travel(1)->seconds();
        $payment->forceFill(['status' => PaymentStatus::REFUNDED, 'metadata' => []])->save();
        $this->assertSame('test', $this->read($order)['state']);
        DB::table('payments')->where('id', $payment->id)->delete();
        $before = DB::table('order_operations_payment_observations')->count();
        $this->assertSame('test', $this->read($order)['state']);
        $this->assertSame($before, DB::table('order_operations_payment_observations')->count());
    }

    public function test_later_test_marker_is_uncertainty_without_rewriting_a_previous_capture_cutoff(): void
    {
        $order = $this->order();
        $payment = $this->payment($order);
        $cutoff = CarbonImmutable::now('UTC')->addSecond();
        $this->travel(2)->seconds();
        $payment->forceFill(['metadata' => ['is_test' => true]])->save();
        $this->assertSame('live', $this->read($order, $cutoff)['state']);
        $this->assertSame('unknown', $this->read($order)['state']);
    }

    public function test_intent_test_marker_change_is_retained_at_its_own_observation_time(): void
    {
        $order = $this->order();
        $intent = PaymentIntent::create(['tenant_id' => $this->tenant->id,
            'order_id' => $order->id, 'invoice_id' => null, 'currency_id' => $this->currency->id,
            'amount' => '100.00', 'provider' => 'paymob', 'status' => PaymentIntentStatus::PENDING]);
        $this->payment($order, ['payment_intent_id' => $intent->id]);
        $cutoff = CarbonImmutable::now('UTC')->addSecond();
        $this->travel(2)->seconds();
        $intent->forceFill(['metadata' => ['is_test' => true]])->save();
        $this->assertSame('live', $this->read($order, $cutoff)['state']);
        $this->assertSame('unknown', $this->read($order)['state']);
    }

    public function test_rolled_back_capture_leaves_no_operational_proof(): void
    {
        $order = $this->order();
        DB::beginTransaction();
        $this->payment($order, ['metadata' => ['is_test' => true]]);
        DB::rollBack();
        $this->assertSame('no_capture', $this->read($order)['state']);
        $this->assertDatabaseCount('order_operations_payment_observations', 0);
    }

    public function test_legacy_refund_touch_does_not_invent_capture_proof(): void
    {
        $order = $this->order();
        $payment = Payment::withoutEvents(fn () => $this->payment($order));
        $payment->forceFill(['status' => PaymentStatus::REFUNDED])->save();
        $this->assertSame('unknown', $this->read($order)['state']);
    }

    public function test_invoice_capture_applies_only_to_frozen_matching_children(): void
    {
        $invoice = Invoice::create(['tenant_id' => $this->tenant->id, 'user_id' => $this->buyer->id,
            'invoice_number' => 'OPS-PAY-1', 'series' => 'standard', 'idempotency_key' => 'ops-pay-1',
            'currency_id' => $this->currency->id, 'subtotal' => '100.00', 'grand_total' => '100.00',
            'discount_total' => '0.00', 'tax_total' => '0.00', 'shipping_total' => '0.00', 'tax_rate' => '0.00',
            'status' => InvoiceStatus::ISSUED, 'issued_at' => now()]);
        $first = $this->order();
        $second = $this->order();
        $this->payment($first, ['order_id' => null, 'invoice_id' => $invoice->id, 'metadata' => ['is_test' => true]]);
        $rows = app(OrderOperationsPaymentProvenanceReadInterface::class)->forOrders((int) $this->tenant->id,
            [['order_id' => (int) $first->id, 'invoice_id' => (int) $invoice->id, 'placement_recorded_at' => $first->created_at?->utc()->format('Y-m-d H:i:s.u')],
                ['order_id' => (int) $second->id, 'invoice_id' => null, 'placement_recorded_at' => $second->created_at?->utc()->format('Y-m-d H:i:s.u')]], CarbonImmutable::now('UTC')->addSecond());
        $this->assertSame('test', $rows[$first->id]['state']);
        $this->assertSame('no_capture', $rows[$second->id]['state']);
    }

    public function test_observed_capture_without_exact_time_still_excludes_test_and_target_batch_is_bounded(): void
    {
        $order = $this->order();
        $this->payment($order, ['paid_at' => null, 'metadata' => ['is_test' => true]]);
        $this->assertSame('test', $this->read($order)['state']);
        $this->expectException(\InvalidArgumentException::class);
        app(OrderOperationsPaymentProvenanceReadInterface::class)->forOrders((int) $this->tenant->id,
            array_map(fn ($id) => ['order_id' => $id, 'invoice_id' => null], range(1, 201)), CarbonImmutable::now('UTC'));
    }

    public function test_capture_timestamp_after_its_observation_is_contradictory(): void
    {
        $order = $this->order();
        $this->payment($order, ['paid_at' => now()->addHour()]);
        $this->assertSame('unknown', $this->read($order, CarbonImmutable::now('UTC')->addDay())['state']);
    }

    public function test_unsupported_captured_amount_is_unknown_instead_of_an_unpaid_order(): void
    {
        $order = $this->order();
        $this->payment($order, ['amount' => '100000000.00']);
        $this->assertSame('unknown', $this->read($order)['state']);
        $this->assertFalse($this->read($order)['provenance_known']);
    }

    public function test_collection_start_does_not_invent_provenance_for_an_earlier_placement(): void
    {
        $order = $this->order();
        $migration = require base_path('Modules/Payment/Database/migrations/2026_11_19_070300_create_order_operations_payment_observations.php');
        $migration->down();
        $this->payment($order, ['metadata' => ['is_test' => true]]);
        $this->travel(60)->seconds();
        $migration->up();
        $this->assertSame('unknown', $this->read($order)['state']);
        $this->payment($order);
        $this->assertSame('unknown', $this->read($order)['state']);
        $this->payment($order, ['metadata' => ['is_test' => true]]);
        $this->assertSame('test', $this->read($order)['state']);
        $this->travel(2)->seconds();
        $new = $this->order();
        $this->assertSame('no_capture', $this->read($new)['state']);
    }

    public function test_missing_or_relative_placement_clock_cannot_claim_clean_provenance(): void
    {
        $order = $this->order();
        foreach ([null, '', 'now', 'tomorrow'] as $clock) {
            $rows = app(OrderOperationsPaymentProvenanceReadInterface::class)->forOrders((int) $this->tenant->id,
                [['order_id' => (int) $order->id, 'invoice_id' => null, 'placement_recorded_at' => $clock]],
                CarbonImmutable::now('UTC')->addSecond());
            $this->assertSame('unknown', $rows[$order->id]['state']);
        }
    }

    public function test_cross_tenant_read_returns_not_found(): void
    {
        $order = $this->order();
        $this->expectException(HttpException::class);
        app(OrderOperationsPaymentProvenanceReadInterface::class)->forOrders($this->tenant->id + 100,
            [['order_id' => (int) $order->id, 'invoice_id' => null]], CarbonImmutable::now('UTC')->addSecond());
    }

    private function order(): Order
    {
        return Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $this->buyer->id,
            'currency_id' => $this->currency->id, 'grand_total' => '100.00']);
    }

    private function payment(Order $order, array $overrides = []): Payment
    {
        return Payment::factory()->create(array_replace(['tenant_id' => $this->tenant->id, 'order_id' => $order->id,
            'invoice_id' => null, 'currency_id' => $this->currency->id, 'amount' => '100.00',
            'status' => PaymentStatus::PAID, 'paid_at' => now()], $overrides));
    }

    private function read(Order $order, ?CarbonImmutable $asOf = null): array
    {
        return app(OrderOperationsPaymentProvenanceReadInterface::class)->forOrders((int) $this->tenant->id,
            [['order_id' => (int) $order->id, 'invoice_id' => $order->invoice_id === null ? null : (int) $order->invoice_id, 'placement_recorded_at' => $order->created_at?->utc()->format('Y-m-d H:i:s.u')]],
            $asOf ?? CarbonImmutable::now('UTC')->addSecond())[$order->id];
    }
}
