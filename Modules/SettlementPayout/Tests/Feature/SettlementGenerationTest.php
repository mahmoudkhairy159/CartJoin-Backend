<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Contracts\MerchantFundingReadInterface;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementApprovalData;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Exceptions\DuplicateSettlementPeriodException;
use Modules\SettlementPayout\App\Exceptions\ImmutableSettlementLineException;
use Modules\SettlementPayout\App\Exceptions\IneligibleApprovalException;
use Modules\SettlementPayout\App\Exceptions\InvalidSettlementPeriodException;
use Modules\SettlementPayout\App\Exceptions\UnresolvedCommissionCaptureException;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Models\SettlementLine;
use Modules\SettlementPayout\App\Support\SettlementMath;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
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
        $secondData = new SettlementGenerationData($this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod('2026-11-11T00:00:00Z', '2026-11-19T00:00:00Z', 'UTC'));
        $second = $this->generation->generate($secondData)->settlement;

        self::assertSame('-36.00', $second->net_amount);
        self::assertSame('90.00', $first->fresh()->net_amount);
        self::assertSame($second->id, $this->generation->generate($secondData)->settlement->id);
        $lines = $second->lines()->get()->keyBy('source_type');
        self::assertSame('-40.00', $lines['refund']->amount);
        self::assertSame('4.00', $lines['commission_reversal']->amount);
        self::assertSame('2026-11-10T18:00:00.000000+00:00', $lines['refund']->metadata['source_effective_at']);
        self::assertSame('2026-11-11 00:00:00', $lines['refund']->getRawOriginal('effective_at'));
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
