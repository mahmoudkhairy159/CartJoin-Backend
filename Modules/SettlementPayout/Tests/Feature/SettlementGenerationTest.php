<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Modules\Commission\App\Enums\CommissionRuleType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Exceptions\ImmutableSettlementLineException;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Models\SettlementLine;
use Modules\SettlementPayout\App\Support\SettlementMath;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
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

    // --- Helpers -------------------------------------------------------

    /**
     * @return array{0: Tenant, 1: Vendor, 2: Currency}
     */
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
        $commission->gross_amount = $amount;
        $commission->commission_base_amount = $amount;
        $commission->commission_amount = $amount;
        // `commission_type` casts to `CommissionRuleType`, a **string**
        // enum ('percentage' / 'fixed'); the literal 1 this fixture used
        // threw `"1" is not a valid backing value` before any assertion ran.
        $commission->commission_type = CommissionRuleType::PERCENTAGE->value;
        $commission->commission_value = '0.00';
        $commission->resolution_source = 'config_default';
        $commission->status = CommissionStatus::AVAILABLE->value;
        $commission->save();

        return $commission;
    }

    private function periodForMonth(): SettlementPeriod
    {
        $start = now()->startOfMonth()->setTimezone('UTC');
        $end = now()->endOfMonth()->setTimezone('UTC');

        return new SettlementPeriod(
            start: $start->toIso8601String(),
            end: $end->toIso8601String(),
            timezone: 'UTC',
        );
    }
}
