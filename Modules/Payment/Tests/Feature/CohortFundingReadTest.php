<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\CohortFundingReadInterface;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

final class CohortFundingReadTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    private Tenant $tenant;

    private User $buyer;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-19 10:00:00', 'UTC'));
        $this->tenant = $this->tenantInContext();
        $this->buyer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->currency = Currency::factory()->create();
    }

    public function test_capture_and_settlement_are_required_and_read_does_not_write(): void
    {
        $order = $this->order();
        $this->assertSame('unpaid', $this->read($order)['state']);
        $this->capture($order);
        $before = DB::table('cohort_payment_evidence')->get()->toJson();
        $this->assertSame('unknown_provenance', $this->read($order)['state']);
        $this->settle($order);
        $this->assertSame(['state' => 'qualified', 'paid_at' => '2026-11-19T10:00:00+00:00', 'settled_order_ids' => [(int) $order->id]], $this->read($order));
        $this->assertSame($before, DB::table('cohort_payment_evidence')->get()->toJson());
        $this->assertSame('unknown_provenance', app(CohortFundingReadInterface::class)->forPurchase(999, null, (int) $order->id, now())['state']);
    }

    public function test_test_capture_remains_excluded_after_markers_and_dates_are_edited(): void
    {
        $order = $this->order();
        $payment = $this->capture($order, ['metadata' => ['is_test' => true]]);
        $this->settle($order);
        $payment->forceFill(['metadata' => ['is_test' => false], 'paid_at' => now()->subMonth()])->save();
        $this->assertSame('test', $this->read($order)['state']);
        $this->assertDatabaseHas('cohort_payment_evidence', ['payment_id' => $payment->id, 'is_test' => 1, 'paid_at' => '2026-11-19 10:00:00']);
    }

    public function test_failed_test_attempt_does_not_poison_a_separate_genuine_capture(): void
    {
        $order = $this->order();
        $this->capture($order, ['status' => PaymentStatus::FAILED, 'paid_at' => null, 'metadata' => ['is_test' => true]]);
        $this->capture($order);
        $this->settle($order);
        $this->assertSame('qualified', $this->read($order)['state']);
    }

    public function test_fully_refunded_capture_retains_original_funding_fact(): void
    {
        $order = $this->order();
        $payment = $this->capture($order);
        $this->settle($order);
        $payment->forceFill(['status' => PaymentStatus::REFUNDED, 'refunded_amount' => '100.00', 'paid_at' => now()->addDay()])->save();
        $order->forceFill(['payment_status' => OrderPaymentStatus::REFUNDED])->save();
        $this->assertSame(['state' => 'qualified', 'paid_at' => '2026-11-19T10:00:00+00:00', 'settled_order_ids' => [(int) $order->id]], $this->read($order));
    }

    public function test_missing_capture_time_is_unknown_not_order_placement_time(): void
    {
        $order = $this->order();
        $this->capture($order, ['paid_at' => null]);
        $this->settle($order);
        $this->assertSame('unknown_time', $this->read($order)['state']);
    }

    public function test_partial_capture_and_future_funding_do_not_qualify(): void
    {
        $order = $this->order();
        $this->capture($order, ['amount' => '50.00']);
        $this->settle($order);
        $this->assertSame('unpaid', $this->read($order)['state']);
        $this->capture($order, ['amount' => '50.00', 'paid_at' => now()->addDay()]);
        $this->assertSame('unpaid', $this->read($order)['state']);
        $this->assertSame('qualified', $this->read($order, now()->addDays(2))['state']);
    }

    public function test_committed_internal_tenders_qualify_at_the_last_required_funding_time(): void
    {
        $order = $this->order(['wallet_total' => '60.00', 'gift_card_total' => '40.00']);
        $this->settle($order, ['internal_tenders_committed_at' => now()->subMinute()]);
        $this->capture($order, ['amount' => '0.00', 'provider' => PaymentGatewayProvider::SYSTEM_CREDIT]);
        $this->assertSame(['state' => 'qualified', 'paid_at' => '2026-11-19T09:59:00+00:00', 'settled_order_ids' => [(int) $order->id]], $this->read($order));
        $other = $this->order(['wallet_total' => '100.00']);
        $this->settle($other, ['internal_tenders_committed_at' => null]);
        $this->assertSame('unknown_time', $this->read($other)['state']);
    }

    public function test_free_order_is_not_a_paid_purchase(): void
    {
        $order = $this->order(['grand_total' => '0.00']);
        $this->settle($order);
        $this->assertSame('unpaid', $this->read($order)['state']);
    }

    public function test_real_manual_capture_service_records_exactly_one_immutable_capture(): void
    {
        $order = $this->order();
        $payment = $this->capture($order, ['status' => PaymentStatus::AWAITING_CONFIRMATION, 'paid_at' => null]);
        $service = app(PaymentServiceInterface::class);
        $service->approveManualCapture((int) $payment->id, TenantAdmin::class, 1);
        $this->settle($order->fresh());
        $this->assertSame('qualified', $this->read($order)['state']);
        $service->approveManualCapture((int) $payment->id, TenantAdmin::class, 1);
        $this->assertSame(1, DB::table('cohort_payment_evidence')->where('payment_id', $payment->id)->count());
        $this->assertDatabaseHas('cohort_payment_evidence', ['payment_id' => $payment->id, 'captured' => 1, 'captured_amount' => '100.00']);
    }

    public function test_late_canonical_intent_marker_is_permanent_and_currency_mismatch_is_unknown(): void
    {
        $order = $this->order();
        $intent = PaymentIntent::create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id,
            'currency_id' => $this->currency->id, 'provider' => 'paymob', 'provider_intent_id' => 'cohort-original-intent',
            'amount' => '100.00', 'status' => PaymentIntentStatus::PENDING]);
        $this->capture($order, ['payment_intent_id' => $intent->id]);
        $this->settle($order);
        $this->assertSame('qualified', $this->read($order)['state']);
        $intent->forceFill(['provider_intent_id' => 'CJTEST-cohort-proof'])->save();
        $intent->forceFill(['provider_intent_id' => 'edited-reference', 'metadata' => ['is_test' => false]])->save();
        $this->assertSame('test', $this->read($order)['state']);
        $other = $this->order();
        $currency = Currency::factory()->create();
        $this->capture($other, ['currency_id' => $currency->id]);
        $this->settle($other);
        $this->assertSame('unknown_provenance', $this->read($other)['state']);
    }

    public function test_loyalty_only_positive_purchase_requires_committed_internal_time(): void
    {
        $order = $this->order(['grand_total' => '0.00', 'loyalty_discount_total' => '100.00']);
        $this->settle($order);
        $this->assertSame('qualified', $this->read($order)['state']);
        $this->assertSame('unpaid', $this->read($order, now()->subSecond())['state']);
    }

    public function test_late_observed_backdated_capture_or_settlement_cannot_rewrite_an_earlier_cutoff(): void
    {
        $captureLate = $this->order();
        $settlementLate = $this->order();
        $this->capture($settlementLate);
        $original = CarbonImmutable::parse('2026-11-19 10:00:00', 'UTC');
        $earlierCutoff = CarbonImmutable::parse('2026-11-20 00:00:00', 'UTC');
        $this->travelTo(CarbonImmutable::parse('2026-11-21 10:00:00', 'UTC'));
        $this->capture($captureLate, ['paid_at' => $original]);
        foreach ([$captureLate, $settlementLate] as $order) {
            $this->settle($order, ['settlement_completed_at' => $original, 'internal_tenders_committed_at' => $original]);
            $this->assertSame('unpaid', $this->read($order, $earlierCutoff)['state']);
            $this->assertSame('qualified', $this->read($order)['state']);
            $this->assertSame('2026-11-19T10:00:00+00:00', $this->read($order)['paid_at']);
        }
    }

    public function test_pre_capture_group_drift_never_funds_original_or_new_purchase(): void
    {
        $original = $this->order();
        $other = $this->order();
        $payment = $this->capture($original, ['status' => PaymentStatus::PENDING, 'paid_at' => null]);
        $payment->forceFill(['order_id' => $other->id, 'status' => PaymentStatus::PAID, 'paid_at' => now()])->save();
        $this->settle($original);
        $this->settle($other);
        $this->assertSame('unknown_provenance', $this->read($original)['state']);
        $this->assertSame('unknown_provenance', $this->read($other)['state']);
        $this->assertDatabaseHas('cohort_payment_evidence', ['payment_id' => $payment->id, 'order_id' => $original->id, 'source_valid' => 0]);
    }

    public function test_legacy_amount_outside_canonical_receipt_range_never_interrupts_financial_writes(): void
    {
        $order = $this->order(['grand_total' => '100000000.00']);
        $payment = $this->capture($order, ['amount' => '100000000.00']);
        $this->settle($order);
        $this->assertSame('100000000.00', (string) $payment->fresh()->amount);
        $this->assertSame('unknown_provenance', $this->read($order)['state']);
        $this->assertDatabaseHas('cohort_payment_evidence', ['payment_id' => $payment->id, 'source_valid' => 0, 'captured_amount' => null]);
    }

    public function test_foreign_intent_and_foreign_invoice_parent_never_qualify(): void
    {
        $order = $this->order();
        $otherTenant = Tenant::factory()->create();
        $this->actWithinTenant($otherTenant);
        $foreignOrder = Order::factory()->create(['tenant_id' => $otherTenant->id, 'user_id' => $this->buyer->id, 'currency_id' => $this->currency->id]);
        $intent = PaymentIntent::create(['tenant_id' => $otherTenant->id, 'order_id' => $foreignOrder->id,
            'currency_id' => $this->currency->id, 'provider' => 'paymob', 'amount' => '100.00', 'status' => PaymentIntentStatus::PENDING]);
        $invoice = Invoice::create(['tenant_id' => $otherTenant->id, 'user_id' => $this->buyer->id,
            'invoice_number' => 'FOREIGN-COHORT-1', 'series' => 'standard', 'idempotency_key' => 'foreign-cohort-1',
            'currency_id' => $this->currency->id, 'subtotal' => '100.00', 'grand_total' => '100.00',
            'discount_total' => '0.00', 'tax_total' => '0.00', 'shipping_total' => '0.00', 'tax_rate' => '0.00',
            'status' => InvoiceStatus::ISSUED, 'issued_at' => now()]);
        $this->actWithinTenant($this->tenant);
        $this->capture($order, ['payment_intent_id' => $intent->id]);
        $this->settle($order);
        $this->assertSame('unknown_provenance', $this->read($order)['state']);
        $this->assertSame('unknown_provenance', app(CohortFundingReadInterface::class)->forPurchase((int) $this->tenant->id, (int) $invoice->id, null, now())['state']);
    }

    public function test_legacy_paid_row_touch_cannot_invent_retained_provenance(): void
    {
        $order = $this->order();
        $payment = $this->capture($order);
        $this->settle($order);
        DB::table('cohort_payment_evidence')->where('payment_id', $payment->id)->delete();
        $payment->forceFill(['metadata' => ['note' => 'legacy edit']])->save();
        $this->assertDatabaseMissing('cohort_payment_evidence', ['payment_id' => $payment->id]);
        $this->assertSame('unknown_provenance', $this->read($order)['state']);
    }

    public function test_invoice_funding_counts_all_settled_children_and_ignores_unfunded_cancelled_children(): void
    {
        $first = $this->order(['grand_total' => '60.00']);
        $invoice = Invoice::create(['tenant_id' => $this->tenant->id, 'user_id' => $this->buyer->id,
            'invoice_number' => 'COHORT-FUNDING-1', 'series' => 'standard', 'idempotency_key' => 'cohort-funding-1',
            'currency_id' => $this->currency->id, 'subtotal' => '100.00', 'grand_total' => '100.00',
            'discount_total' => '0.00', 'tax_total' => '0.00', 'shipping_total' => '0.00', 'tax_rate' => '0.00',
            'status' => InvoiceStatus::ISSUED, 'issued_at' => now()]);
        $first->forceFill(['invoice_id' => $invoice->id])->save();
        $second = $this->order(['grand_total' => '40.00', 'invoice_id' => $invoice->id]);
        $this->order(['grand_total' => '20.00', 'invoice_id' => $invoice->id, 'status' => 'cancelled']);
        $this->capture($first, ['invoice_id' => $invoice->id, 'order_id' => null]);
        $this->settle($first);
        $this->assertSame('unknown_provenance', app(CohortFundingReadInterface::class)->forPurchase((int) $this->tenant->id, (int) $invoice->id, null, now())['state']);
        $this->settle($second);
        $this->assertSame('qualified', app(CohortFundingReadInterface::class)->forPurchase((int) $this->tenant->id, (int) $invoice->id, null, now())['state']);
    }

    private function order(array $overrides = []): Order
    {
        return Order::factory()->create(array_replace(['tenant_id' => $this->tenant->id, 'user_id' => $this->buyer->id,
            'currency_id' => $this->currency->id, 'grand_total' => '100.00'], $overrides));
    }

    private function capture(Order $order, array $overrides = []): Payment
    {
        return Payment::factory()->create(array_replace(['tenant_id' => $this->tenant->id, 'order_id' => $order->id,
            'invoice_id' => null, 'currency_id' => $this->currency->id, 'amount' => '100.00',
            'status' => PaymentStatus::PAID, 'paid_at' => now()], $overrides));
    }

    private function settle(Order $order, array $overrides = []): void
    {
        $order->forceFill(array_replace(['payment_status' => OrderPaymentStatus::PAID,
            'settlement_completed_at' => now(), 'settlement_review_at' => null, 'internal_tenders_committed_at' => now()], $overrides))->save();
    }

    private function read(Order $order, $asOf = null): array
    {
        return app(CohortFundingReadInterface::class)->forPurchase((int) $this->tenant->id, null, (int) $order->id, $asOf ?? now());
    }
}
