<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\MerchantFundingReadInterface;
use Modules\Payment\App\Contracts\OrderOperationsPaymentProvenanceReadInterface;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\MerchantFundingReceipt;
use Modules\Payment\App\Models\Payment;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

final class MerchantFundingReceiptTest extends TestCase
{
    use ActsWithinTenantContext,RefreshDatabase;

    private Tenant $tenant;

    private Currency $currency;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock('2026-11-19T10:00:00.123456Z');
        $this->tenant = $this->tenantInContext();
        $this->currency = Currency::factory()->create();
        $this->buyer = User::factory()->create(['tenant_id' => null]);
        foreach (['merchant_funding_rollout', 'order_operations_payment_rollout'] as $table) {
            DB::table($table)->update(['recorded_at' => '2026-11-01 00:00:00.000000']);
        }
    }

    private function clock(string $time): void
    {
        Carbon::setTestNow(CarbonImmutable::parse($time));
        CarbonImmutable::setTestNow(CarbonImmutable::parse($time));
    }

    private function order(array $a = []): Order
    {
        return Order::factory()->create(array_replace(['tenant_id' => $this->tenant->id, 'user_id' => $this->buyer->id, 'currency_id' => $this->currency->id, 'grand_total' => '100.00'], $a));
    }

    private function capture(Order $o, array $a = []): Payment
    {
        return Payment::factory()->create(array_replace(['tenant_id' => $this->tenant->id, 'order_id' => $o->id, 'invoice_id' => null, 'currency_id' => $this->currency->id, 'amount' => '100.00', 'status' => PaymentStatus::PAID, 'paid_at' => now()], $a));
    }

    private function settle(Order $o, array $a = []): void
    {
        $o->forceFill(array_replace(['payment_status' => OrderPaymentStatus::PAID, 'settlement_completed_at' => now(), 'internal_tenders_committed_at' => now(), 'settlement_review_at' => null], $a))->save();
    }

    private function read(Order $o, ?string $cutoff = null): array
    {
        return app(MerchantFundingReadInterface::class)->forOrders((int) $this->tenant->id, [(int) $o->id], $cutoff === null ? CarbonImmutable::now('UTC')->addSecond() : CarbonImmutable::parse($cutoff))[$o->id];
    }

    public function test_qualification_uses_full_proof_observation_microsecond_not_backdated_bank_time(): void
    {
        $o = $this->order();
        $this->capture($o, ['paid_at' => now()->subHour()]);
        $this->assertSame('unknown', $this->read($o)['state']);
        $this->clock('2026-11-19T11:00:00.654321Z');
        $this->settle($o);
        $r = $this->read($o);
        $this->assertSame('observed', $r['state']);
        $this->assertSame('2026-11-19T11:00:00.654321+00:00', $r['occurred_at']);
        $this->assertNotSame('observed', $this->read($o, '2026-11-19T11:00:00.654321Z')['state']);
        $this->assertSame('observed', $this->read($o, '2026-11-19T11:00:00.654322Z')['state']);
    }

    public function test_later_refund_and_current_amount_changes_never_recompute_frozen_qualification(): void
    {
        $o = $this->order();
        $p = $this->capture($o);
        $this->settle($o);
        $before = $this->read($o);
        $count = DB::table('merchant_funding_observations')->count();
        $this->clock('2026-11-20T11:00:00.000001Z');
        $p->forceFill(['status' => PaymentStatus::REFUNDED, 'refunded_amount' => '100.00', 'amount' => '1.00'])->save();
        $o->forceFill(['grand_total' => '1.00', 'payment_status' => OrderPaymentStatus::REFUNDED])->save();
        $this->assertSame($before, $this->read($o));
        $this->assertSame($count, DB::table('merchant_funding_observations')->count());
    }

    public function test_failed_test_attempt_does_not_taint_separate_genuine_capture_but_captured_test_does(): void
    {
        $o = $this->order();
        $this->capture($o, ['status' => PaymentStatus::FAILED, 'paid_at' => null, 'metadata' => ['is_test' => true]]);
        $this->capture($o);
        $this->settle($o);
        $this->assertSame('observed', $this->read($o)['state']);
        $test = $this->order();
        $p = $this->capture($test, ['metadata' => ['is_test' => true]]);
        $this->settle($test);
        $p->forceFill(['metadata' => []])->save();
        $this->assertSame('test', $this->read($test)['state']);
    }

    public function test_pending_cod_free_and_missing_settlement_cannot_qualify(): void
    {
        $cod = $this->order();
        $this->capture($cod, ['status' => PaymentStatus::AWAITING_CONFIRMATION, 'paid_at' => null]);
        $this->assertSame('not_observed', $this->read($cod)['state']);
        $free = $this->order(['grand_total' => '0.00']);
        $this->settle($free);
        $this->assertSame('not_observed', $this->read($free)['state']);
        $unsettled = $this->order();
        $this->capture($unsettled);
        $this->assertSame('unknown', $this->read($unsettled)['state']);
        $this->assertDatabaseCount('merchant_funding_receipts', 0);
    }

    public function test_manual_capture_service_and_first_settlement_produce_one_receipt_only(): void
    {
        $o = $this->order();
        $p = $this->capture($o, ['status' => PaymentStatus::AWAITING_CONFIRMATION, 'paid_at' => null]);
        $this->settle($o);
        app(PaymentServiceInterface::class)->approveManualCapture((int) $p->id, TenantAdmin::class, 1);
        $this->assertSame('observed', $this->read($o)['state']);
        app(PaymentServiceInterface::class)->approveManualCapture((int) $p->id, TenantAdmin::class, 1);
        $o->touch();
        $this->assertDatabaseCount('merchant_funding_receipts', 1);
    }

    public function test_parent_transaction_rollback_removes_receipts_with_financial_evidence(): void
    {
        $o = $this->order();
        $level = DB::transactionLevel();
        DB::beginTransaction();
        $this->capture($o);
        $this->settle($o);
        $this->assertDatabaseCount('merchant_funding_receipts', 1);
        DB::rollBack($level);
        $this->assertDatabaseCount('merchant_funding_receipts', 0);
        $this->assertDatabaseCount('merchant_funding_observations', 0);
    }

    public function test_no_ordinary_legacy_touch_backfills_and_missing_rollout_is_unknown(): void
    {
        $o = $this->order();
        $this->capture($o);
        $this->settle($o);
        DB::table('merchant_funding_receipts')->delete();
        DB::table('merchant_funding_observation_orders')->delete();
        DB::table('merchant_funding_observations')->delete();
        $o->touch();
        $this->assertDatabaseCount('merchant_funding_receipts', 0);
        DB::table('merchant_funding_rollout')->delete();
        $this->assertSame('unknown', $this->read($o)['state']);
    }

    public function test_wrong_resolved_tenant_cannot_read_an_explicit_order_id(): void
    {
        $o = $this->order();
        $other = Tenant::factory()->create();
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('');
        app(MerchantFundingReadInterface::class)->forOrders((int) $other->id, [(int) $o->id], CarbonImmutable::now()->addSecond());
    }

    public function test_receipt_models_reject_financial_fact_mutation(): void
    {
        $o = $this->order();
        $this->capture($o);
        $this->settle($o);
        $r = MerchantFundingReceipt::query()->firstOrFail();
        $this->expectException(\DomainException::class);
        $r->forceFill(['funded_at' => now()->subDay()])->save();
    }

    public function test_missing_time_is_unknown_and_late_backdated_capture_uses_current_observation_clock(): void
    {
        $unknown = $this->order();
        $this->capture($unknown, ['paid_at' => null]);
        $this->settle($unknown);
        $this->assertSame('unknown', $this->read($unknown)['state']);
        $late = $this->order();
        $this->settle($late);
        $this->clock('2026-11-20T11:00:00.000007Z');
        $this->capture($late, ['paid_at' => '2026-11-19 10:00:00']);
        $this->assertSame('2026-11-20T11:00:00.000007+00:00', $this->read($late)['occurred_at']);
        $this->assertNotSame('observed', $this->read($late, '2026-11-20T00:00:00Z')['state']);
    }

    public function test_funding_migration_has_working_down_and_does_not_remove_source_payments_or_orders(): void
    {
        $o = $this->order();
        $this->capture($o);
        $this->settle($o);
        $migration = require base_path('Modules/Payment/Database/migrations/2026_11_19_100200_create_merchant_funding_receipts.php');
        $migration->down();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('unknown', $this->read($o)['state']);
        $migration->up();
        $o->touch();
        $this->assertDatabaseCount('merchant_funding_receipts', 0);
    }

    public function test_retained_payment_provenance_is_not_truncated_after_four_thousand_observations(): void
    {
        $o = $this->order();
        $this->capture($o);
        $this->settle($o);
        $row = (array) DB::table('order_operations_payment_observations')->first();
        unset($row['id']);
        $rows = [];
        for ($i = 0; $i < 4005; $i++) {
            $copy = $row;
            $copy['fingerprint'] = hash('sha256', 'retained-observation-'.$i);
            $rows[] = $copy;
        }
        foreach (array_chunk($rows, 100) as $page) {
            DB::table('order_operations_payment_observations')->insert($page);
        }
        $read = app(OrderOperationsPaymentProvenanceReadInterface::class)->forOrders((int) $this->tenant->id, [['order_id' => (int) $o->id, 'invoice_id' => null, 'placement_recorded_at' => '2026-11-19 10:00:00']], CarbonImmutable::now()->addSecond());
        $this->assertSame('live', $read[$o->id]['state']);
        $this->assertTrue($read[$o->id]['provenance_known']);
    }
}
