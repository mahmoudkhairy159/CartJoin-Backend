<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Contracts\MerchantFundingReadInterface;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\SettlementPayout\App\Contracts\SellerBalanceServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationRunServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPaymentEvidenceServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementSettingServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementApprovalData;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\SettlementCadence;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Exceptions\DuplicateSettlementPeriodException;
use Modules\SettlementPayout\App\Exceptions\ImmutableSettlementLineException;
use Modules\SettlementPayout\App\Exceptions\IneligibleApprovalException;
use Modules\SettlementPayout\App\Exceptions\InvalidSettlementPeriodException;
use Modules\SettlementPayout\App\Exceptions\SellerBalanceConflictException;
use Modules\SettlementPayout\App\Exceptions\SettlementSourceBlockedException;
use Modules\SettlementPayout\App\Exceptions\UnresolvedCommissionCaptureException;
use Modules\SettlementPayout\App\Jobs\CloseSettlementGenerationRun;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Models\SettlementLine;
use Modules\SettlementPayout\App\Repositories\SettlementLineRepository;
use Modules\SettlementPayout\App\Support\SettlementMath;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;
use Modules\Tenant\App\Exceptions\TenantFinanceHistoryRetained;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Backs spec US2 / REQ-058-003..008 — reproducibility, idempotency under
 * repetition, no-activity ad-hoc behaviour, hash validation, and immutability.
 */
class SettlementGenerationTest extends TestCase
{
    use RefreshDatabase;

    private SettlementGenerationServiceInterface $generation;

    private Tenant $tenant;

    private Vendor $vendor;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-19T12:00:00Z'));
        $this->generation = $this->app->make(SettlementGenerationServiceInterface::class);

        [$this->tenant, $this->vendor, $this->currency] = $this->seedRelationship();
    }

    public function test_shipping_refund_debits_check_posted_keys_in_one_batch(): void
    {
        $this->seedCommission('25.00');
        $first = $this->periodForMonth();
        $this->generation->generate(new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id, $first));
        $this->travel(2)->hours();
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id]);
        $refunds = Refund::factory()->count(8)->create([
            'tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'currency_id' => $this->currency->id,
            'amount' => '1.25', 'shipping_amount' => '1.25', 'status' => RefundStatus::SUCCEEDED,
            'settled_at' => now()->subHours(3), // Late evidence for an already closed period.
        ]);
        $keys = $refunds->map(fn (Refund $refund) => "tenant:{$this->tenant->id}:refund_shipping:{$refund->id}")->all();
        $data = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id, new SettlementPeriod($first->end, now()->toIso8601String(), 'UTC'));

        $balances = $this->app->make(SellerBalanceServiceInterface::class);
        $scope = [$this->tenant->id, $this->vendor->id, $this->currency->id];
        $balance = $balances->show(...$scope);
        self::assertSame('10.00', $balance['unposted_refund_debits']);
        self::assertSame('15.00', $balance['available_to_payout']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $statement = $this->generation->generate($data)->settlement;
            $checks = array_filter(DB::getQueryLog(), fn (array $query) => str_starts_with(strtolower($query['query']), 'select')
                && str_contains($query['query'], 'settlement_lines')
                && array_intersect([...$keys, "tenant:{$this->tenant->id}:refund_shipping:"], $query['bindings']) !== []);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $debits = $statement->lines()->where('source_type', 'refund_shipping')->get();
        self::assertEqualsCanonicalizing($keys, $debits->pluck('source_event_key')->all());
        self::assertSame('-10.00', SettlementMath::normalizeScale((string) $debits->sum('amount')));
        self::assertCount(1, $checks);
        $balance = $balances->show(...$scope);
        self::assertSame('0.00', $balance['unposted_refund_debits']);
        self::assertSame('15.00', $balance['available_to_payout']);
        self::assertSame($statement->id, $this->generation->generate($data)->settlement->id);
    }

    public function test_shipping_refund_requires_the_order_currency(): void
    {
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'currency_id' => Currency::factory()->create()->id]);
        Refund::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'currency_id' => $this->currency->id,
            'amount' => '2.00', 'shipping_amount' => '2.00', 'status' => RefundStatus::SUCCEEDED, 'settled_at' => now()->subHour()]);

        $this->expectException(SellerBalanceConflictException::class);
        $this->generation->generate(new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id, $this->periodForMonth()));
    }

    #[TestWith(['amount'])]
    #[TestWith(['vendor_id'])]
    #[TestWith(['currency_id'])]
    public function test_shipping_refund_rejects_conflicting_posted_evidence(string $field): void
    {
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id]);
        $refund = Refund::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'currency_id' => $this->currency->id,
            'amount' => '2.00', 'shipping_amount' => '2.00', 'status' => RefundStatus::SUCCEEDED, 'settled_at' => now()->subHour()]);
        $this->generation->generate(new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id, $this->periodForMonth()));
        if ($field === 'amount') {
            DB::table('refunds')->where('id', $refund->id)->update(['shipping_amount' => '1.00']);
        } else {
            DB::table('settlement_lines')->where('source_type', 'refund_shipping')->where('source_id', $refund->id)->update([$field => null]);
        }

        $this->expectException(SellerBalanceConflictException::class);
        $this->app->make(SellerBalanceServiceInterface::class)->show($this->tenant->id, $this->vendor->id, $this->currency->id);
    }

    public function test_generate_creates_a_closed_statement_with_reproducible_totals(): void
    {
        $this->seedCommission('100.00');
        $this->seedCommission('50.00');

        $period = $this->periodForMonth();

        $result = $this->generation->generate(new SettlementGenerationData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: $this->currency->id,
            period: $period,
            scheduled: false,
        ));

        $this->assertSame('created', $result->outcome);
        $this->assertNotNull($result->settlement);
        $this->assertSame(SettlementStatus::CLOSED, $result->settlement->status);

        // net_amount equals the bcmath sum of lines.
        $linesSum = SettlementLine::where('settlement_id', $result->settlement->id)
            ->sum('amount');
        $this->assertSame('150.00', SettlementMath::normalizeScale((string) $linesSum));
        $this->assertSame('150.00', (string) $result->settlement->net_amount);

        // Hash validates.
        $hashLines = SettlementLine::where('settlement_id', $result->settlement->id)
            ->get()
            ->map(fn ($l) => [
                'source_event_key' => $l->source_event_key,
                'line_type' => $l->line_type->value,
                'amount' => (string) $l->amount,
            ])->all();
        $this->assertSame(
            SourceEventKeyBuilder::calculationHash($hashLines),
            $result->settlement->calculation_hash,
        );
    }

    public function test_cod_custody_blocks_close_then_posts_only_the_seller_collected_principal(): void
    {
        [$order, $payment] = $this->paymentWithSale();
        $service = $this->app->make(SettlementPaymentEvidenceServiceInterface::class);
        OrderItemCommission::where('tenant_id', $this->tenant->id)->where('order_id', $order->id)
            ->update(['created_at' => now()->subMinutes(100), 'available_at' => now()->subMinutes(90)]);
        $data = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod($this->periodForMonth()->start, now()->subMinutes(75)->toIso8601String(), 'UTC'));

        try {
            $this->generation->generate($data);
            $this->fail('Expected an unverified COD custody hold.');
        } catch (SettlementSourceBlockedException $hold) {
            $this->assertSame('unproven_cod_custody', $hold->sourceHold->reason);
        }
        $this->assertDatabaseHas('settlement_finance_exceptions', ['order_id' => $order->id]);
        $input = $this->paymentEvidenceInput($order, $payment, 4, 'carrier:receipt');
        $entry = $service->submit($this->tenant->id, 1, $input);
        $this->assertSame($entry->id, $service->submit($this->tenant->id, 1, $input)->id);
        $this->assertSame('-100.00', $entry->seller_effect);
        $this->assertSame($payment->paid_at->toIso8601String(), $entry->ledger_effective_at->toIso8601String());
        try {
            $service->review($this->tenant->id, 1, $entry->id, true, 'Compared carrier and bank records.');
            $this->fail('Expected independent review to be enforced.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $service->review($this->tenant->id, 2, $entry->id, true, 'Compared carrier and bank records.');
        $statement = $this->generation->generate($data)->settlement;
        $this->assertSame('-10.00', $statement->net_amount);
        $this->assertSame('-100.00', $statement->lines()->where('source_type', 'seller_cod_collected')->firstOrFail()->amount);
        $this->assertNotNull($entry->fresh()->posted_at);
        $this->assertSame($statement->id, $this->generation->generate($data)->settlement->id);
        $this->assertSame(1, $statement->lines()->where('source_type', 'seller_cod_collected')->count());
    }

    public function test_processor_chargeback_and_partial_reversal_have_distinct_replay_safe_lines(): void
    {
        [$order, $payment] = $this->paymentWithSale('paymob');
        $service = $this->app->make(SettlementPaymentEvidenceServiceInterface::class);
        $input = $this->paymentEvidenceInput($order, $payment, 1, 'provider:debit', '40.00') + [
            'case_reference' => 'case-123', 'provider_transaction_reference' => 'payment-test-123',
        ];
        $debit = $service->submit($this->tenant->id, 1, $input);
        $balance = $this->app->make(SellerBalanceServiceInterface::class)->show($this->tenant->id, $this->vendor->id, $this->currency->id);
        $this->assertSame('40.00', $balance['unposted_payment_evidence_debits']);
        $service->review($this->tenant->id, 2, $debit->id, true, 'Matched processor ledger debit.');
        $credit = $service->submit($this->tenant->id, 1, array_replace($input, [
            'kind' => 2, 'reverses_id' => $debit->id, 'reference' => 'provider:credit', 'amount' => '10.00',
        ]));
        $service->review($this->tenant->id, 2, $credit->id, true, 'Matched processor ledger credit.');
        try {
            $service->submit($this->tenant->id, 1, array_replace($input, [
                'kind' => 2, 'reverses_id' => $debit->id, 'reference' => 'provider:excess', 'amount' => '30.01',
            ]));
            $this->fail('Expected the cumulative reversal cap to be enforced.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $second = $service->submit($this->tenant->id, 1, array_replace($input, [
            'kind' => 7, 'reverses_id' => $debit->id, 'reference' => 'provider:second-debit', 'amount' => '5.00',
        ]));
        $service->review($this->tenant->id, 2, $second->id, true, 'Matched the second processor ledger debit.');
        $statement = $this->generation->generate(new SettlementGenerationData(
            $this->tenant->id, $this->vendor->id, $this->currency->id, $this->periodForMonth(),
        ))->settlement;
        $this->assertSame('55.00', $statement->net_amount);
        $this->assertSame(['-40.00', '-5.00'], $statement->lines()->where('source_type', 'chargeback')->orderBy('id')->pluck('amount')->all());
        $this->assertSame('10.00', $statement->lines()->where('source_type', 'chargeback_reversal')->firstOrFail()->amount);
    }

    public function test_shared_chargeback_cannot_exceed_its_processor_movement_across_orders(): void
    {
        [$first, $payment] = $this->paymentWithSale('paymob');
        $second = Order::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id]);
        $item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $second->id, 'vendor_id' => $this->vendor->id]);
        $this->seedCommission('10.00')->update(['order_id' => $second->id, 'order_item_id' => $item->id, 'gross_amount' => '100.00']);
        $buyer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $invoice = Invoice::create(['tenant_id' => $this->tenant->id, 'invoice_number' => 'INV-SHARED', 'series' => 'standard',
            'user_id' => $buyer->id, 'idempotency_key' => 'invoice-chargeback', 'currency_id' => $this->currency->id,
            'subtotal' => '220.00', 'discount_total' => '0.00', 'tax_total' => '0.00', 'shipping_total' => '0.00',
            'grand_total' => '220.00', 'tax_rate' => '0.00', 'status' => InvoiceStatus::ISSUED, 'issued_at' => now()]);
        $intent = PaymentIntent::create(['tenant_id' => $this->tenant->id, 'invoice_id' => $invoice->id, 'provider' => 'paymob',
            'amount' => '220.00', 'currency_id' => $this->currency->id, 'status' => 'succeeded']);
        $payment->update(['order_id' => null, 'invoice_id' => $invoice->id, 'payment_intent_id' => $intent->id, 'amount' => '220.00']);
        foreach ([$first, $second] as $order) {
            $order->forceFill(['invoice_id' => $invoice->id])->save();
            \DB::table('payment_intent_order_allocations')->insert(['tenant_id' => $this->tenant->id, 'payment_intent_id' => $intent->id,
                'order_id' => $order->id, 'currency_id' => $this->currency->id, 'external_amount' => '110.00', 'wallet_amount' => '0.00', 'gift_card_amount' => '0.00']);
        }
        $service = $this->app->make(SettlementPaymentEvidenceServiceInterface::class);
        $shared = ['case_reference' => 'shared-case', 'provider_transaction_reference' => 'payment-test-123',
            'movement_reference' => 'processor-debit', 'movement_amount' => '75.00'];
        $debit = $service->submit($this->tenant->id, 1, $this->paymentEvidenceInput($first, $payment, 1, 'provider:order-one', '40.00') + $shared);
        $secondInput = $this->paymentEvidenceInput($second, $payment, 1, 'provider:order-two', '35.01') + $shared;
        try {
            $service->submit($this->tenant->id, 1, $secondInput);
            $this->fail('The approved and pending source allocations must stay within the processor debit.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $other = $service->submit($this->tenant->id, 1, array_replace($secondInput, ['amount' => '35.00']));
        $service->review($this->tenant->id, 2, $debit->id, true, 'Verified first order allocation in the bank evidence.');
        $data = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id, $this->periodForMonth());
        try {
            $this->generation->generate($data);
            $this->fail('A pending allocation must block settlement for the shared payment.');
        } catch (SettlementSourceBlockedException $hold) {
            $this->assertSame('unallocated_shared_chargeback', $hold->sourceHold->reason);
        }
        $service->review($this->tenant->id, 2, $other->id, true, 'Verified second order allocation in the bank evidence.');
        $this->assertSame('-40.00', $debit->fresh()->seller_effect);
        $this->assertSame('-35.00', $other->fresh()->seller_effect);
        $this->assertSame('105.00', $this->generation->generate($data)->settlement->net_amount);
    }

    public function test_mixed_cod_custody_respects_the_frozen_internal_tender(): void
    {
        [$order, $payment] = $this->paymentWithSale();
        $intent = PaymentIntent::create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'provider' => 'cod',
            'amount' => '70.00', 'currency_id' => $this->currency->id, 'status' => 'succeeded']);
        $payment->update(['payment_intent_id' => $intent->id, 'amount' => '70.00']);
        \DB::table('payment_intent_order_allocations')->insert(['tenant_id' => $this->tenant->id, 'payment_intent_id' => $intent->id,
            'order_id' => $order->id, 'currency_id' => $this->currency->id, 'external_amount' => '70.00', 'wallet_amount' => '30.00', 'gift_card_amount' => '10.00']);
        $service = $this->app->make(SettlementPaymentEvidenceServiceInterface::class);
        $input = $this->paymentEvidenceInput($order, $payment, 4, 'cod:mixed', '70.00');
        try {
            $service->submit($this->tenant->id, 1, $input + ['seller_principal' => '55.00']);
            $this->fail('The held merchandise amount must cover the externally funded merchandise.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $entry = $service->submit($this->tenant->id, 1, $input + ['seller_principal' => '60.00']);
        $service->review($this->tenant->id, 2, $entry->id, true, 'Verified the carrier collected 60 merchandise and 10 shipping.');
        $statement = $this->generation->generate(new SettlementGenerationData(
            $this->tenant->id, $this->vendor->id, $this->currency->id, $this->periodForMonth(),
        ))->settlement;
        $this->assertSame('30.00', $statement->net_amount);
        $this->assertSame('-60.00', $statement->lines()->where('source_type', 'seller_cod_collected')->firstOrFail()->amount);
    }

    #[TestWith(['0.00', '40.00'])]
    #[TestWith(['2.00', '42.00'])]
    public function test_seller_paid_cod_refund_requires_payer_proof_and_neutralizes_the_matching_principal(string $shipping, string $total): void
    {
        [$order, $payment] = $this->paymentWithSale();
        $service = $this->app->make(SettlementPaymentEvidenceServiceInterface::class);
        $collection = $service->submit($this->tenant->id, 1, $this->paymentEvidenceInput($order, $payment, 4, 'cod:collection'));
        $service->review($this->tenant->id, 2, $collection->id, true, 'Verified seller as the cash recipient.');
        $data = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id, $this->periodForMonth());
        $this->assertSame('-10.00', $this->generation->generate($data)->settlement->net_amount);
        $this->travel(2)->hours();
        $refund = Refund::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'payment_id' => $payment->id,
            'currency_id' => $this->currency->id, 'amount' => $total, 'shipping_amount' => $shipping, 'status' => 3, 'destination' => 1,
            'created_at' => now()->subHours(2), 'settled_at' => now()->subMinutes(90)]);
        RefundItem::factory()->create(['refund_id' => $refund->id, 'order_item_id' => OrderItem::where('order_id', $order->id)->value('id'),
            'quantity' => 0, 'amount' => '40.00', 'tax_amount' => '0.00']);
        $next = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod($data->period->end, now()->toIso8601String(), 'UTC'));
        try {
            $this->generation->generate($next);
            $this->fail('Expected a hold for unknown external COD refund payer.');
        } catch (SettlementSourceBlockedException $hold) {
            $this->assertSame('unproven_cod_refund_payer', $hold->sourceHold->reason);
        }
        $proof = $service->submit($this->tenant->id, 1, $this->paymentEvidenceInput($order, $payment, 6, 'cod:refund', $total) + ['refund_id' => $refund->id]);
        $service->review($this->tenant->id, 2, $proof->id, true, 'Verified the seller paid the original tender refund.');
        $statement = $this->generation->generate($next)->settlement;
        $this->assertSame('-40.00', $statement->lines()->where('source_type', 'refund')->firstOrFail()->amount);
        $this->assertSame(bcsub('0', $shipping, 2), SettlementMath::normalizeScale((string) $statement->lines()->where('source_type', 'refund_shipping')->sum('amount')));
        $this->assertSame($total, $statement->lines()->where('source_type', 'seller_cod_refunded')->firstOrFail()->amount);
        $this->assertSame(1, $statement->lines()->where('source_type', 'commission_reversal')->count());
    }

    public function test_payment_evidence_api_requires_scoped_distinct_finance_actors_and_audit_payload(): void
    {
        [$order, $payment] = $this->paymentWithSale();
        $endpoint = '/api/tenant/v1/settlement-payment-evidence';
        $input = $this->paymentEvidenceInput($order, $payment, 3, 'bank:cod-claim');
        $this->postJson($endpoint, $input)->assertUnauthorized();
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 'all']);
        $submitter = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id, 'is_active' => 1]);
        $reviewer = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id, 'is_active' => 1]);
        $this->tenant->update(['is_active' => 1]);
        $this->actingAs($submitter, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->postJson($endpoint, $input + ['tenant_id' => $this->tenant->id])->assertUnprocessable();
        $id = $this->postJson($endpoint, $input)->assertCreated()->assertJsonPath('data.can_review', false)->json('data.id');
        $this->postJson($endpoint, $input)->assertOk()->assertJsonPath('data.id', $id);
        $review = ['approved' => true, 'note' => 'Matched the bank deposit to this sale.'];
        $this->postJson("{$endpoint}/{$id}/review", $review)->assertConflict();
        $this->actingAs($reviewer, 'tenant-api')->getJson($endpoint.'?pending=1')->assertOk()->assertJsonPath('data.items.0.id', $id);
        $this->postJson("{$endpoint}/{$id}/review", $review)->assertOk()->assertJsonPath('data.approved', true);
        $other = Tenant::factory()->create(['is_active' => 1]);
        $otherRole = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => 'all']);
        $foreignReviewer = TenantAdmin::factory()->create(['tenant_id' => $other->id, 'role_id' => $otherRole->id, 'is_active' => 1]);
        $this->actingAs($foreignReviewer, 'tenant-api')->withHeader('X-Tenant-ID', (string) $other->id);
        $this->postJson("{$endpoint}/{$id}/review", $review)->assertNotFound();
    }

    private function paymentWithSale(string $provider = 'cod'): array
    {
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id, 'wallet_total' => '0.00', 'gift_card_total' => '0.00', 'placed_at' => now()->subHours(3)]);
        $item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'order_id' => $order->id]);
        $this->seedCommission('10.00')->update(['order_id' => $order->id, 'order_item_id' => $item->id, 'gross_amount' => '100.00']);
        $payment = Payment::factory()->paid()->create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id,
            'currency_id' => $this->currency->id, 'provider' => $provider, 'provider_transaction_id' => $provider === 'paymob' ? 'payment-test-123' : null,
            'paid_at' => now()->subHours(2), 'amount' => '110.00']);

        return [$order, $payment];
    }

    private function paymentEvidenceInput(Order $order, Payment $payment, int $kind, string $reference, string $amount = '110.00'): array
    {
        return ['order_id' => $order->id, 'payment_id' => $payment->id, 'kind' => $kind, 'amount' => $amount,
            'reference' => $reference, 'evidence_sha256' => str_repeat('a', 64), 'effective_at' => now()->subHour()->toIso8601String()];
    }

    public function test_vendor_payable_is_sale_less_commission_not_the_platform_fee(): void
    {
        $commission = $this->seedCommission('10.00');
        $commission->gross_amount = '100.00';
        $commission->commission_base_amount = '100.00';
        $commission->commission_value = '10.00';
        $commission->save();

        $statement = $this->generation->generate(new SettlementGenerationData(
            $this->tenant->id, $this->vendor->id, $this->currency->id, $this->periodForMonth(),
        ))->settlement;

        self::assertSame('90.00', (string) $statement->net_amount);
        self::assertSame('100.00', (string) $statement->gross_amount);
        self::assertSame('10.00', (string) $statement->commission_amount);
        self::assertSame('90.00', SettlementMath::normalizeScale((string) $statement->lines()->sum('amount')));
    }

    public function test_repeat_generation_is_idempotent(): void
    {
        $this->seedCommission('25.00');
        $period = $this->periodForMonth();
        $data = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id, $period);

        $first = $this->generation->generate($data);
        $second = $this->generation->generate($data);

        $this->assertSame('created', $first->outcome);
        $this->assertSame('existing', $second->outcome);
        $this->assertSame($first->settlement->id, $second->settlement->id);

        $this->assertCount(1, Settlement::where('tenant_id', $this->tenant->id)->get());
    }

    public function test_ad_hoc_empty_request_returns_no_activity(): void
    {
        $result = $this->generation->generate(new SettlementGenerationData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: $this->currency->id,
            period: $this->periodForMonth(),
            scheduled: false,
        ));

        $this->assertSame('no-activity', $result->outcome);
        $this->assertNull($result->settlement);
    }

    public function test_future_or_reversed_windows_cannot_close_or_consume_financial_sources(): void
    {
        $commission = $this->seedCommission('10.00');
        foreach ([['2026-11-01T00:00:00Z', '2026-12-01T00:00:00Z'],
            ['2026-11-18T00:00:00Z', '2026-11-17T00:00:00Z']] as [$start, $end]) {
            try {
                $this->generation->generate(new SettlementGenerationData($this->tenant->id, $this->vendor->id,
                    $this->currency->id, new SettlementPeriod($start, $end, 'UTC')));
                self::fail('Only an elapsed half-open financial window can close.');
            } catch (InvalidSettlementPeriodException) {
                self::assertDatabaseCount('settlements', 0);
                self::assertSame(CommissionStatus::AVAILABLE, $commission->fresh()->status);
            }
        }
    }

    public function test_marked_commissions_are_settled_after_generation(): void
    {
        $commission = $this->seedCommission('80.00');

        $this->generation->generate(new SettlementGenerationData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: $this->currency->id,
            period: $this->periodForMonth(),
        ));

        $this->assertSame(
            CommissionStatus::SETTLED->value,
            (int) $commission->fresh()->status->value,
        );
    }

    public function test_vendor_without_an_approved_current_workspace_is_hidden_during_generation(): void
    {
        $unlinked = Vendor::factory()->create();
        try {
            $this->generation->generate(new SettlementGenerationData($this->tenant->id, $unlinked->id,
                $this->currency->id, $this->periodForMonth()));
            self::fail('An unapproved or foreign workspace is hidden.');
        } catch (HttpException $error) {
            self::assertSame(404, $error->getStatusCode());
        }
        self::assertDatabaseCount('settlements', 0);
    }

    public function test_adjacent_half_open_periods_are_distinct_and_repeat_is_idempotent(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-10T12:00:00Z'));
        $this->seedCommission('10.00');
        $this->travelTo(CarbonImmutable::parse('2026-11-12T12:00:00Z'));
        $this->seedCommission('20.00');
        $this->travelTo(CarbonImmutable::parse('2026-11-19T12:00:00Z'));
        $firstData = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-11-01T00:00:00Z', '2026-11-11T00:00:00Z', 'UTC'));
        $secondData = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-11-11T00:00:00Z', '2026-11-19T00:00:00Z', 'UTC'));
        $first = $this->generation->generate($firstData)->settlement;
        $second = $this->generation->generate($secondData)->settlement;
        self::assertNotSame($first->id, $second->id);
        self::assertSame('10.00', (string) $first->net_amount);
        self::assertSame('20.00', (string) $second->net_amount);
        self::assertSame($first->id, $this->generation->generate($firstData)->settlement->id);
        self::assertSame($second->id, $this->generation->generate($secondData)->settlement->id);
        try {
            $this->generation->generate(new SettlementGenerationData($this->tenant->id, $this->vendor->id,
                $this->currency->id, new SettlementPeriod('2026-11-05T00:00:00Z', '2026-11-13T00:00:00Z', 'UTC')));
            self::fail('A partial overlap is a conflict, not an unrelated existing statement.');
        } catch (DuplicateSettlementPeriodException) {
            self::assertDatabaseCount('settlements', 2);
        }
    }

    public function test_equivalent_offset_and_utc_windows_share_the_same_normalized_statement(): void
    {
        $this->seedCommission('10.00');
        $offset = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-11-01T02:00:00+02:00', '2026-11-19T14:00:00+02:00', 'Africa/Cairo'));
        $statement = $this->generation->generate($offset)->settlement;
        self::assertSame('2026-11-01 00:00:00', $statement->getRawOriginal('period_start'));
        self::assertSame('2026-11-19 12:00:00', $statement->getRawOriginal('period_end'));
        $utc = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-11-01T00:00:00Z', '2026-11-19T12:00:00Z', 'UTC'));
        self::assertSame($statement->id, $this->generation->generate($utc)->settlement->id);
    }

    public function test_late_succeeded_refund_and_its_missing_fee_reversal_post_to_next_open_period(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-10T12:00:00Z'));
        $settings = $this->app->make(SettlementSettingServiceInterface::class);
        $balances = $this->app->make(SellerBalanceServiceInterface::class);
        $payouts = $this->app->make(SettlementPayoutServiceInterface::class);
        $seller = [(int) $this->tenant->id, (int) $this->vendor->id, (int) $this->currency->id];
        $settings->upsert($seller[0], $seller[1], [
            'currency_id' => $seller[2], 'cadence' => SettlementCadence::MANUAL->value,
            'minimum_payout_amount' => '80.00', 'payout_delay_days' => 2,
        ]);
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id, 'grand_total' => '100.00']);
        $item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'order_id' => $order->id, 'line_total' => '100.00']);
        $commission = $this->seedCommission('10.00');
        $commission->update(['order_id' => $order->id, 'order_item_id' => $item->id, 'gross_amount' => '100.00']);

        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        $firstData = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-11-01T00:00:00Z', '2026-11-11T00:00:00Z', 'UTC'));
        $first = $this->generation->generate($firstData)->settlement;
        self::assertSame('90.00', $first->net_amount);

        $refund = Refund::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id,
            'currency_id' => $this->currency->id, 'amount' => '40.00', 'status' => 3,
            'settled_at' => CarbonImmutable::parse('2026-11-10T18:00:00Z')]);
        RefundItem::factory()->create(['refund_id' => $refund->id, 'order_item_id' => $item->id,
            'quantity' => 0, 'amount' => '40.00', 'tax_amount' => '0.00']);

        $this->travelTo(CarbonImmutable::parse('2026-11-19T12:00:00Z'));
        $unposted = $balances->show(...$seller);
        self::assertSame('90.00', $unposted['posted_balance']);
        self::assertSame('40.00', $unposted['unposted_refund_debits']);
        self::assertSame('50.00', $unposted['available_to_payout']);
        try {
            \DB::transaction(function () use ($balances, $first): void {
                \DB::table('tenants')->where('id', $this->tenant->id)->lockForUpdate()->first();
                $balances->assertPayable($first);
            });
            self::fail('The original full payout must be blocked after the late refund.');
        } catch (SellerBalanceConflictException) {
            self::assertSame(SettlementStatus::CLOSED, $first->fresh()->status);
        }

        $replacementCurrency = Currency::factory()->create();
        $settings->upsert($seller[0], $seller[1], ['currency_id' => $replacementCurrency->id, 'cadence' => SettlementCadence::MANUAL->value]);
        self::assertTrue($balances->show(...$seller)['wind_down']);
        self::assertSame('0.00', $balances->show($seller[0], $seller[1], $replacementCurrency->id)['net_balance']);

        $secondData = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-11-11T00:00:00Z', '2026-11-19T00:00:00Z', 'UTC'));
        $second = $this->generation->generate($secondData)->settlement;

        self::assertSame('-36.00', $second->net_amount);
        self::assertTrue($second->settings_snapshot['wind_down']);
        self::assertSame(2, $second->settings_snapshot['payout_delay_days']);
        self::assertSame('0.00', $balances->show(...$seller)['unposted_refund_debits']);
        self::assertSame('90.00', $first->fresh()->net_amount);
        self::assertSame($second->id, $this->generation->generate($secondData)->settlement->id);
        $lines = $second->lines()->get()->keyBy('source_type');
        self::assertSame('-40.00', $lines['refund']->amount);
        self::assertSame('4.00', $lines['commission_reversal']->amount);
        self::assertSame('2026-11-10T18:00:00.000000+00:00', $lines['refund']->metadata['source_effective_at']);
        self::assertSame('2026-11-11 00:00:00', $lines['refund']->getRawOriginal('effective_at'));
        $posted = app(SettlementLineRepository::class)->postedSourceSelection(...$seller);
        self::assertContains((int) $lines['refund']->source_id, $posted->postedRefundItems->pluck('captured_item.id')->map(intval(...))->all());

        $payouts->dispute($seller[0], $second->id, 'Review the refund debit', 1, 'TenantAdmin');
        self::assertSame('54.00', $balances->show(...$seller)['available_to_payout']);
        $payouts->resolveDispute($seller[0], $second->id, 1, 'TenantAdmin');
        $payouts->dispute($seller[0], $first->id, 'Review the sale credit', 1, 'TenantAdmin');
        $disputed = $balances->show(...$seller);
        self::assertSame('90.00', $disputed['disputed_credit']);
        self::assertSame('0.00', $disputed['available_to_payout']);
        $payouts->resolveDispute($seller[0], $first->id, 1, 'TenantAdmin');

        $payouts->rollForward($seller[0], $first->id, 'Net the later refund before paying', 1);
        $third = $this->generation->generate(new SettlementGenerationData($seller[0], $seller[1], $seller[2],
            new SettlementPeriod('2026-11-19T00:00:00Z', '2026-11-19T12:00:00Z', 'UTC')))->settlement;
        self::assertSame('54.00', $third->net_amount);
        self::assertSame('0.00', $third->carry_forward_amount);
        self::assertSame('90.00', $first->fresh()->net_amount);
        self::assertSame('54.00', $balances->show(...$seller)['posted_balance']);
    }

    public function test_manual_close_uses_a_durable_run_and_rechecks_permissions_before_writing(): void
    {
        Bus::fake([CloseSettlementGenerationRun::class]);
        $this->travelTo(CarbonImmutable::parse('2026-11-19T12:00:00Z'));
        $this->seedCommission('25.00');
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 'all']);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id, 'is_active' => 1]);
        $this->actingAs($actor, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $period = $this->periodForMonth();
        $url = '/api/tenant/v1/settlement-generation-runs';
        $body = ['vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id, 'from' => $period->start, 'to' => $period->end];

        $id = $this->postJson($url, $body)->assertAccepted()->assertJsonPath('data.status', 'queued')->json('data.id');
        $this->assertDatabaseMissing('settlements', ['tenant_id' => $this->tenant->id]);
        $this->postJson($url, $body)->assertAccepted()->assertJsonPath('data.id', $id);
        $service = $this->app->make(SettlementGenerationRunServiceInterface::class);
        $service->run($this->tenant->id, $id, 1);
        $this->getJson($url.'/'.$id)->assertOk()->assertJsonPath('data.status', 'queued');

        $role->update(['permission_type' => 'custom']);
        $service->run($this->tenant->id, $id, 2);
        $this->assertDatabaseHas('settlement_generation_runs', ['id' => $id, 'reason' => 'access_revoked']);
        $this->assertDatabaseMissing('settlements', ['tenant_id' => $this->tenant->id]);

        $role->update(['permission_type' => 'all']);
        $this->actingAs($actor, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->postJson($url, $body)->assertAccepted()->assertJsonPath('data.id', $id);
        $service->run($this->tenant->id, $id, 3);
        $run = $this->getJson($url.'/'.$id)->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertDatabaseHas('settlements', ['id' => $run->json('data.settlement_id'), 'net_amount' => '25.00']);
        $this->postJson($url, $body)->assertAccepted()->assertJsonPath('data.status', 'completed');

        try {
            $this->tenant->delete();
            self::fail('A tenant with a closed statement must retain its finance records.');
        } catch (TenantFinanceHistoryRetained) {
            $this->assertDatabaseHas('tenants', ['id' => $this->tenant->id]);
            $this->assertDatabaseHas('settlements', ['id' => $run->json('data.settlement_id')]);
        }
    }

    public function test_balance_and_roll_forward_api_enforce_tenant_scope_and_permissions(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19T12:00:00Z'));
        $this->seedCommission('25.00');
        $statement = $this->generation->generate(new SettlementGenerationData(
            $this->tenant->id, $this->vendor->id, $this->currency->id, $this->periodForMonth(),
        ))->settlement;

        $balanceUrl = '/api/tenant/v1/settlement-balances/'.$this->vendor->id.'/'.$this->currency->id;
        $rollForwardUrl = '/api/tenant/v1/settlements/'.$statement->id.'/roll-forward';
        $reason = ['reason' => 'Carry unpaid credit to the next close'];

        $this->getJson($balanceUrl)->assertUnauthorized();

        $otherTenant = Tenant::factory()->create(['is_active' => 1]);
        $otherRole = TenantRole::create(['tenant_id' => $otherTenant->id, 'permission_type' => 'all']);
        $otherAdmin = TenantAdmin::factory()->create(['tenant_id' => $otherTenant->id, 'role_id' => $otherRole->id, 'is_active' => 1]);
        $this->actingAs($otherAdmin, 'tenant-api')->withHeader('X-Tenant-ID', (string) $otherTenant->id);
        $this->getJson($balanceUrl)->assertNotFound();
        $this->postJson($rollForwardUrl, $reason)->assertNotFound();

        $limitedRole = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 'custom']);
        $limitedAdmin = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $limitedRole->id, 'is_active' => 1]);
        $this->actingAs($limitedAdmin, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->getJson($balanceUrl)->assertForbidden();
        $this->postJson($rollForwardUrl, $reason)->assertForbidden();

        $financeRole = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 'all']);
        $financeAdmin = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $financeRole->id, 'is_active' => 1]);
        $this->actingAs($financeAdmin, 'tenant-api');
        $this->getJson($balanceUrl)->assertOk()
            ->assertJsonPath('data.payable', '25.00')
            ->assertJsonPath('data.receivable', '0.00');
        $this->postJson($rollForwardUrl, [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($rollForwardUrl, $reason)->assertOk()
            ->assertJsonPath('data.balance_rolled_forward_by_id', $financeAdmin->id)
            ->assertJsonPath('data.net_amount', '25.00');
        $this->postJson($rollForwardUrl, $reason)->assertOk()->assertJsonPath('data.id', $statement->id);
    }

    public function test_a_later_close_leaves_a_preceding_open_gap_unsettled(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-15T12:00:00Z'));
        $this->seedCommission('10.00');
        $this->travelTo(CarbonImmutable::parse('2026-02-01T12:00:00Z'));
        $january = $this->generation->generate(new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-01-01T00:00:00Z', '2026-02-01T00:00:00Z', 'UTC')))->settlement;

        $this->travelTo(CarbonImmutable::parse('2026-03-15T12:00:00Z'));
        $gap = $this->seedCommission('30.00');
        $this->travelTo(CarbonImmutable::parse('2026-04-15T12:00:00Z'));
        $this->seedCommission('40.00');
        $this->travelTo(CarbonImmutable::parse('2026-05-01T12:00:00Z'));
        $april = $this->generation->generate(new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-04-01T00:00:00Z', '2026-05-01T00:00:00Z', 'UTC')))->settlement;

        self::assertSame('40.00', $april->net_amount);
        self::assertSame(CommissionStatus::AVAILABLE, $gap->fresh()->status);
        self::assertSame('10.00', $january->fresh()->net_amount);

        $march = $this->generation->generate(new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-03-01T00:00:00Z', '2026-04-01T00:00:00Z', 'UTC')))->settlement;
        self::assertSame('30.00', $march->net_amount);
        self::assertSame(CommissionStatus::SETTLED, $gap->fresh()->status);
        self::assertSame('40.00', $april->fresh()->net_amount);
    }

    public function test_only_capture_failures_with_known_funding_in_the_selected_period_block_closing(): void
    {
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id, 'grand_total' => '100.00']);
        $item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'order_id' => $order->id]);
        \DB::table('commission_capture_failures')->insert(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'order_id' => $order->id, 'order_item_id' => $item->id, 'failure_class' => \DomainException::class, 'failure_reason' => 'Controlled failure.',
            'created_at' => '2026-11-10 09:00:00']);
        $this->mock(MerchantFundingReadInterface::class)->shouldReceive('forOrders')
            ->with((int) $this->tenant->id, [(int) $order->id], \Mockery::type(CarbonImmutable::class))
            ->twice()->andReturn([$order->id => ['state' => 'observed', 'occurred_at' => '2026-11-10T10:00:00Z']]);
        $generation = $this->app->make(SettlementGenerationServiceInterface::class);

        $outside = $generation->generate(new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-11-11T00:00:00Z', '2026-11-18T00:00:00Z', 'UTC')));
        self::assertSame('no-activity', $outside->outcome);
        $this->expectException(UnresolvedCommissionCaptureException::class);
        $generation->generate(new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-11-08T00:00:00Z', '2026-11-11T00:00:00Z', 'UTC')));
    }

    public function test_subsecond_windows_are_rejected_instead_of_silently_widening_the_financial_period(): void
    {
        $this->expectException(InvalidSettlementPeriodException::class);
        $this->generation->generate(new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-11-01T00:00:00.500000Z', '2026-11-19T00:00:00Z', 'UTC')));
    }

    public function test_lines_are_immutable_after_close(): void
    {
        $this->seedCommission('10.00');
        $result = $this->generation->generate(new SettlementGenerationData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: $this->currency->id,
            period: $this->periodForMonth(),
        ));

        $line = SettlementLine::where('settlement_id', $result->settlement->id)->first();

        $this->expectException(ImmutableSettlementLineException::class);
        $line->guardMutable();
    }

    public function test_actual_model_writes_cannot_change_closed_or_disputed_lines_or_reparent_them(): void
    {
        $this->seedCommission('10.00');
        $statement = $this->generation->generate(new SettlementGenerationData(
            $this->tenant->id, $this->vendor->id, $this->currency->id, $this->periodForMonth(),
        ))->settlement;
        $statement->update(['status' => SettlementStatus::DISPUTED]);
        $lineId = $statement->lines()->firstOrFail()->id;
        foreach (['update', 'delete', 'reparent', 'append'] as $operation) {
            $line = SettlementLine::findOrFail($lineId);
            $line->setRelation('settlement', new Settlement(['status' => SettlementStatus::GENERATING]));
            try {
                match ($operation) {
                    'update' => $line->update(['amount' => '900.00']),
                    'delete' => $line->delete(),
                    'reparent' => $line->update(['settlement_id' => 999999]),
                    'append' => tap($line->replicate(), function ($newLine): void {
                        $newLine->source_event_key = 'controlled-invalid-append';
                        $newLine->save();
                    }),
                };
                self::fail('Closed/disputed financial lines cannot be '.$operation.'d.');
            } catch (ImmutableSettlementLineException) {
                self::assertSame('10.00', (string) $statement->fresh()->net_amount);
            }
        }
        self::assertSame(2, $statement->lines()->count());
    }

    // --- Helpers -------------------------------------------------------

    /**
     * @return array{0: Tenant, 1: Vendor, 2: Currency}
     */
    public function test_below_minimum_balance_carries_once_without_duplicating_statement_lines(): void
    {
        \DB::table('tenant_vendor_settlement_settings')->insert([
            'tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id, 'cadence' => 1, 'timezone' => 'UTC',
            'payout_delay_days' => 0, 'minimum_payout_amount' => '100.00', 'is_enabled' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-11-15T10:00:00Z'));
        $this->seedCommission('40.00');
        $this->travelTo(CarbonImmutable::parse('2026-12-01T00:00:00Z'));
        $first = $this->generation->generate(new SettlementGenerationData($this->tenant->id, $this->vendor->id,
            $this->currency->id, new SettlementPeriod('2026-11-01T00:00:00Z', '2026-12-01T00:00:00Z', 'UTC')))->settlement;
        self::assertSame('40.00', (string) $first->net_amount);
        self::assertSame('40.00', SettlementMath::normalizeScale((string) $first->lines()->sum('amount')));
        self::assertSame('40.00', (string) $first->carry_forward_amount);

        $this->travelTo(CarbonImmutable::parse('2026-12-15T10:00:00Z'));
        $this->seedCommission('70.00');
        $this->travelTo(CarbonImmutable::parse('2027-01-01T00:00:00Z'));
        $secondData = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-12-01T00:00:00Z', '2027-01-01T00:00:00Z', 'UTC'));
        $second = $this->generation->generate($secondData)->settlement;
        self::assertSame('110.00', (string) $second->net_amount);
        self::assertSame('110.00', SettlementMath::normalizeScale((string) $second->lines()->sum('amount')));
        self::assertSame('0.00', (string) $second->carry_forward_amount);
        self::assertSame($second->id, $this->generation->generate($secondData)->settlement->id);
        \DB::table('tenant_vendor_settlement_settings')->where('tenant_id', $this->tenant->id)
            ->where('vendor_id', $this->vendor->id)->update(['minimum_payout_amount' => '0.00']);
        try {
            app(SettlementPayoutServiceInterface::class)->approve(
                new SettlementApprovalData($this->tenant->id, $first->id,
                    0, null, null, null, 'carried-balance-approval'));
            self::fail('A carried balance cannot be paid from the original statement.');
        } catch (IneligibleApprovalException $error) {
            self::assertStringContainsString('carried to a later statement', $error->getMessage());
        }

        $this->travelTo(CarbonImmutable::parse('2027-01-15T10:00:00Z'));
        $this->seedCommission('10.00');
        $this->travelTo(CarbonImmutable::parse('2027-02-01T00:00:00Z'));
        $third = $this->generation->generate(new SettlementGenerationData($this->tenant->id, $this->vendor->id,
            $this->currency->id, new SettlementPeriod('2027-01-01T00:00:00Z', '2027-02-01T00:00:00Z', 'UTC')))->settlement;
        self::assertSame('10.00', (string) $third->net_amount);
        self::assertSame(1, \DB::table('settlement_lines')->where('source_event_key',
            SourceEventKeyBuilder::forCarryForward($this->tenant->id, $first->id))->count());
        foreach ([$first, $second, $third] as $statement) {
            $payload = $statement->lines()->orderBy('id')->get()->map(fn ($line) => [
                'source_event_key' => $line->source_event_key, 'line_type' => $line->line_type->value,
                'amount' => (string) $line->amount,
            ])->all();
            self::assertSame($statement->calculation_hash, SourceEventKeyBuilder::calculationHash($payload));
        }
    }

    private function seedRelationship(): array
    {
        $tenant = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        $currency = Currency::factory()->create();

        \DB::table('tenant_vendors')->insert([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'status' => 2, // APPROVED
            'commission_percentage' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tenant, $vendor, $currency];
    }

    private function seedCommission(string $amount): OrderItemCommission
    {
        $commission = new OrderItemCommission;
        $commission->tenant_id = $this->tenant->id;
        $commission->vendor_id = $this->vendor->id;
        $commission->currency_id = $this->currency->id;
        $commission->order_id = rand(1, 1000000);
        $commission->order_item_id = rand(1, 1000000);
        // This helper's amount is the vendor's expected net. A valid 50%
        // commission snapshot retains both the gross sale and platform fee.
        $commission->gross_amount = bcmul($amount, '2', 2);
        $commission->commission_base_amount = bcmul($amount, '2', 2);
        $commission->commission_amount = $amount;
        // `commission_type` casts to `CommissionRuleType`, a **string**
        // enum ('percentage' / 'fixed'); the literal 1 this fixture used
        // threw `"1" is not a valid backing value` before any assertion ran.
        $commission->commission_type = CommissionRuleType::PERCENTAGE->value;
        $commission->commission_value = '50.00';
        $commission->resolution_source = 'config_default';
        $commission->status = CommissionStatus::AVAILABLE->value;
        $commission->created_at = now()->subSeconds(5);
        $commission->save();

        return $commission;
    }

    private function periodForMonth(): SettlementPeriod
    {
        $start = now()->startOfMonth()->setTimezone('UTC');
        $end = now()->setTimezone('UTC');

        return new SettlementPeriod(
            start: $start->toIso8601String(),
            end: $end->toIso8601String(),
            timezone: 'UTC',
        );
    }
}
