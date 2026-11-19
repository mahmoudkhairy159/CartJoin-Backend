<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Contracts\OrderOperationsReadInterface;
use Modules\SettlementPayout\App\Contracts\MerchantLifecycleStatementReadInterface;
use Modules\SettlementPayout\App\Contracts\MerchantStatementReconciliationInterface;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Exceptions\ImmutableSettlementException;
use Modules\SettlementPayout\App\Jobs\ReconcileMerchantStatement;
use Modules\SettlementPayout\App\Models\MerchantStatementReconciliation;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Models\SettlementLine;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class MerchantStatementReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Vendor $vendor;

    private Settlement $statement;

    private array $manifest;

    private CarbonImmutable $inception;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-11-10T09:00:00.000000Z'));
        DB::table('merchant_statement_rollout')->where('id', 1)->update(['recorded_at' => '2026-10-01 00:00:00.000000']);
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create();
        $currency = Currency::factory()->create();
        $this->inception = CarbonImmutable::parse('2026-11-01T00:00:00.000000Z');
        $this->statement = Settlement::create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'currency_id' => $currency->id, 'settlement_number' => 'TEST-RECONCILE', 'period_start' => '2026-11-01',
            'period_end' => '2026-12-01', 'gross_amount' => '100.00', 'commission_amount' => '10.00',
            'net_amount' => '90.00', 'carry_forward_amount' => '0.00', 'status' => SettlementStatus::GENERATING]);
        $this->manifest = [];
        foreach ([['sale', 1, '100.00'], ['commission', 2, '-10.00']] as [$kind, $type, $amount]) {
            $key = SourceEventKeyBuilder::forFinancialSource($this->tenant->id, $kind, 901);
            SettlementLine::create(['tenant_id' => $this->tenant->id, 'settlement_id' => $this->statement->id,
                'vendor_id' => $this->vendor->id, 'currency_id' => $currency->id, 'source_id' => 901,
                'source_type' => $kind, 'line_type' => $type, 'amount' => $amount, 'source_event_key' => $key,
                'effective_at' => now()]);
            $this->manifest[] = ['source_event_key' => $key, 'source_type' => $kind, 'source_id' => 901,
                'line_type' => $type, 'amount' => $amount, 'order_id' => 501];
        }
        $this->statement->update(['status' => SettlementStatus::CLOSED, 'closed_at' => now(),
            'calculation_hash' => SourceEventKeyBuilder::calculationHash($this->manifest)]);
        $this->provenance();
    }

    public function test_public_coverage_rollout_is_utc_iso_with_microseconds_without_rewriting_storage(): void
    {
        $stored = '2026-10-01 00:00:00.123456';
        DB::table('merchant_statement_rollout')->where('id', 1)->update(['recorded_at' => $stored]);
        $result = $this->read();
        self::assertSame('2026-10-01T00:00:00.123456+00:00', $result['coverage']['source_rollout_at']);
        self::assertSame($stored, DB::table('merchant_statement_rollout')->where('id', 1)->value('recorded_at'));
    }

    public function test_closing_approving_or_paying_is_not_reconciliation_and_job_records_exact_microseconds_once(): void
    {
        $this->service()->recordGenerated($this->statement, $this->manifest);
        self::assertSame('unknown', $this->read()['reconciled_statement']['state']);
        $this->statement->update(['status' => SettlementStatus::PAID, 'paid_at' => now()]);
        self::assertDatabaseCount('merchant_statement_reconciliations', 0);
        $this->travelTo(CarbonImmutable::parse('2026-11-10T09:30:01.654321Z'));
        (new ReconcileMerchantStatement($this->tenant->id, $this->statement->id))->handle($this->service());
        self::assertTrue($this->service()->reconcile($this->tenant->id, $this->statement->id));
        self::assertDatabaseCount('merchant_statement_reconciliations', 1);
        $fact = $this->read()['reconciled_statement'];
        self::assertSame('observed', $fact['state']);
        self::assertSame('2026-11-10T09:30:01.654321+00:00', $fact['occurred_at']);
        self::assertTrue($fact['first_proven']);
        self::assertSame('unknown', $this->read('2026-11-10T09:30:01.654321Z')['reconciled_statement']['state']);
    }

    public function test_hash_or_money_corruption_never_produces_a_success_receipt(): void
    {
        $this->service()->recordGenerated($this->statement, $this->manifest);
        DB::table('settlement_lines')->where('settlement_id', $this->statement->id)->where('line_type', 1)->update(['amount' => '110.00']);
        self::assertFalse($this->service()->reconcile($this->tenant->id, $this->statement->id));
        self::assertDatabaseCount('merchant_statement_reconciliations', 0);
        self::assertSame('unknown', $this->read()['reconciled_statement']['state']);
    }

    public function test_test_money_is_excluded_and_unknown_provenance_stays_pending(): void
    {
        $this->service()->recordGenerated($this->statement, $this->manifest);
        $this->provenance(false);
        self::assertFalse($this->service()->reconcile($this->tenant->id, $this->statement->id));
        self::assertSame('unknown', $this->read()['reconciled_statement']['state']);
        $this->provenance(true, true);
        self::assertTrue($this->service()->reconcile($this->tenant->id, $this->statement->id));
        self::assertSame('not_observed', $this->read()['reconciled_statement']['state']);
        self::assertSame(1, $this->read()['coverage']['test_excluded']);
    }

    public function test_legacy_close_cannot_be_backfilled_and_origin_rolls_back_with_producer(): void
    {
        self::assertFalse($this->service()->reconcile($this->tenant->id, $this->statement->id));
        try {
            DB::transaction(function (): void {
                $this->service()->recordGenerated($this->statement, $this->manifest);
                throw new \RuntimeException('Controlled producer rollback');
            });
        } catch (\RuntimeException $error) {
            self::assertSame('Controlled producer rollback', $error->getMessage());
        }
        self::assertDatabaseCount('merchant_statement_origins', 0);
        self::assertDatabaseCount('merchant_statement_reconciliations', 0);
    }

    public function test_provenance_after_the_first_two_hundred_orders_is_not_truncated(): void
    {
        $extra = [];
        for ($index = 1; $index <= 201; $index++) {
            $sourceId = 1000 + $index;
            $key = SourceEventKeyBuilder::forFinancialSource($this->tenant->id, 'sale', $sourceId);
            $extra[] = ['tenant_id' => $this->tenant->id, 'settlement_id' => $this->statement->id,
                'vendor_id' => $this->vendor->id, 'currency_id' => $this->statement->currency_id,
                'source_id' => $sourceId, 'source_type' => 'sale', 'line_type' => 1, 'amount' => '0.00',
                'source_event_key' => $key, 'effective_at' => now(), 'created_at' => now(), 'updated_at' => now()];
            $this->manifest[] = ['source_event_key' => $key, 'source_type' => 'sale', 'source_id' => $sourceId,
                'line_type' => 1, 'amount' => '0.00', 'order_id' => $sourceId];
        }
        DB::table('settlement_lines')->insert($extra);
        DB::table('settlements')->where('id', $this->statement->id)->update([
            'calculation_hash' => SourceEventKeyBuilder::calculationHash($this->manifest)]);
        $this->statement->refresh();
        $this->mock(OrderOperationsReadInterface::class, function ($mock): void {
            $mock->shouldReceive('forOrders')->twice()->andReturnUsing(function ($tenantId, array $ids): array {
                self::assertLessThanOrEqual(200, count($ids));
                $facts = [];
                foreach ($ids as $id) {
                    $facts[$id] = ['order_id' => $id, 'vendor_id' => $this->vendor->id,
                        'provenance_known' => true, 'is_test' => $id === 1201, 'coverage' => ['owner_proven' => true]];
                }

                return $facts;
            });
        });
        $this->service()->recordGenerated($this->statement, $this->manifest);
        self::assertTrue($this->service()->reconcile($this->tenant->id, $this->statement->id));
        self::assertSame('not_observed', $this->read()['reconciled_statement']['state']);
        self::assertSame(1, $this->read()['coverage']['test_excluded']);
    }

    public function test_late_provenance_records_the_actual_verification_time_instead_of_the_close_time(): void
    {
        $this->service()->recordGenerated($this->statement, $this->manifest);
        $this->provenance(false);
        self::assertFalse($this->service()->reconcile($this->tenant->id, $this->statement->id));
        $this->travelTo(CarbonImmutable::parse('2026-11-12T11:00:00.123456Z'));
        $this->provenance();
        self::assertTrue($this->service()->reconcile($this->tenant->id, $this->statement->id));
        self::assertSame('unknown', $this->read()['reconciled_statement']['state']);
        self::assertSame('2026-11-12T11:00:00.123456+00:00',
            $this->read('2026-11-13T00:00:00Z')['reconciled_statement']['occurred_at']);
    }

    public function test_pending_dispatch_is_repairable_without_changing_money(): void
    {
        $this->service()->recordGenerated($this->statement, $this->manifest);
        // Simulate a lost first dispatch; only the persisted origin survives.
        Queue::fake();
        self::assertSame(1, $this->service()->queuePending());
        Queue::assertPushed(ReconcileMerchantStatement::class, 1);
        self::assertSame('90.00', (string) $this->statement->fresh()->net_amount);
    }

    public function test_closed_headers_cannot_be_reopened_rewritten_or_deleted_even_from_a_stale_instance(): void
    {
        foreach (['reopen', 'rewrite', 'delete', 'stale'] as $operation) {
            $statement = $this->statement->fresh();
            if ($operation === 'stale') {
                $statement->setRawAttributes(array_replace($statement->getAttributes(), ['status' => 1, 'closed_at' => null]), true);
            }
            try {
                match ($operation) {
                    'reopen' => $statement->forceFill(['status' => SettlementStatus::GENERATING, 'closed_at' => null])->save(),
                    'rewrite', 'stale' => $statement->forceFill(['net_amount' => '900.00'])->save(),
                    'delete' => $statement->delete(),
                };
                self::fail('A closed financial statement cannot be '.$operation.'d.');
            } catch (ImmutableSettlementException) {
                self::assertSame('90.00', (string) $this->statement->fresh()->net_amount);
            }
        }
        self::assertSame(2, $this->statement->lines()->count());
    }

    public function test_context_switch_hides_previously_loaded_statement_and_line_writes(): void
    {
        $statement = $this->statement->fresh();
        $line = $statement->lines()->firstOrFail();
        $other = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($other, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        foreach ([$statement, $line] as $model) {
            foreach (['update', 'delete'] as $operation) {
                try {
                    if ($operation === 'delete') {
                        $model->delete();
                    } else {
                        $model->update($model instanceof Settlement ? ['approval_note' => 'wrong tenant'] : ['amount' => '900.00']);
                    }
                    self::fail('Previously loaded foreign financial rows remain hidden.');
                } catch (HttpException $error) {
                    self::assertSame(404, $error->getStatusCode());
                }
            }
        }
    }

    public function test_clock_regression_cannot_publish_a_receipt_before_its_origin(): void
    {
        $this->service()->recordGenerated($this->statement, $this->manifest);
        $this->travelTo(CarbonImmutable::parse('2026-11-10T08:59:59.999999Z'));
        self::assertFalse($this->service()->reconcile($this->tenant->id, $this->statement->id));
        self::assertDatabaseCount('merchant_statement_reconciliations', 0);
        $this->travelTo(CarbonImmutable::parse('2026-11-10T09:00:01.000001Z'));
        self::assertTrue($this->service()->reconcile($this->tenant->id, $this->statement->id));
    }

    public function test_carried_balance_requires_its_original_verified_same_currency_source(): void
    {
        DB::table('settlements')->where('id', $this->statement->id)->update(['carry_forward_amount' => '90.00']);
        $this->statement->refresh();
        $this->service()->recordGenerated($this->statement, $this->manifest);
        $later = $this->statement->replicate();
        $later->fill(['settlement_number' => 'STL-CARRIED-TEST', 'period_start' => '2026-12-01',
            'period_end' => '2027-01-01', 'gross_amount' => '0.00', 'commission_amount' => '0.00',
            'carry_forward_amount' => '0.00', 'status' => SettlementStatus::GENERATING, 'closed_at' => null]);
        $later->save();
        $key = SourceEventKeyBuilder::forCarryForward($this->tenant->id, $this->statement->id);
        SettlementLine::create(['tenant_id' => $this->tenant->id, 'settlement_id' => $later->id,
            'vendor_id' => $this->vendor->id, 'currency_id' => $later->currency_id, 'source_id' => $this->statement->id,
            'source_type' => 'carry_forward', 'line_type' => 8, 'amount' => '90.00',
            'source_event_key' => $key, 'effective_at' => now()]);
        $carry = [['source_event_key' => $key, 'source_type' => 'carry_forward', 'source_id' => $this->statement->id,
            'line_type' => 8, 'amount' => '90.00', 'order_id' => null]];
        $later->update(['status' => SettlementStatus::CLOSED, 'calculation_hash' => SourceEventKeyBuilder::calculationHash($carry)]);
        $this->service()->recordGenerated($later, $carry);
        self::assertFalse($this->service()->reconcile($this->tenant->id, $later->id));
        self::assertTrue($this->service()->reconcile($this->tenant->id, $this->statement->id));
        DB::table('merchant_statement_reconciliations')->where('statement_id', $this->statement->id)->update([
            'occurred_at' => '2026-11-10 10:00:00.000000', 'recorded_at' => '2026-11-10 10:00:00.000000']);
        self::assertFalse($this->service()->reconcile($this->tenant->id, $later->id));
        DB::table('merchant_statement_reconciliations')->where('statement_id', $this->statement->id)->update([
            'occurred_at' => '2026-11-10 09:00:00.000000', 'recorded_at' => '2026-11-10 09:00:00.000000']);
        $originalCurrency = $this->statement->currency_id;
        // Simulate external data corruption to test the verifier as well as
        // the model guard, which separately prevents this application write.
        DB::table('settlements')->where('id', $this->statement->id)->update(['currency_id' => Currency::factory()->create()->id]);
        self::assertFalse($this->service()->reconcile($this->tenant->id, $later->id));
        DB::table('settlements')->where('id', $this->statement->id)->update(['currency_id' => $originalCurrency]);
        self::assertTrue($this->service()->reconcile($this->tenant->id, $later->id));
        self::assertDatabaseCount('merchant_statement_reconciliations', 2);
    }

    public function test_receipts_are_immutable_and_cross_tenant_reads_return_404(): void
    {
        $this->service()->recordGenerated($this->statement, $this->manifest);
        self::assertTrue($this->service()->reconcile($this->tenant->id, $this->statement->id));
        try {
            MerchantStatementReconciliation::firstOrFail()->update(['is_test' => 1]);
            self::fail('Immutable reconciliation receipt');
        } catch (\LogicException $error) {
            self::assertStringContainsString('immutable', $error->getMessage());
        }
        $other = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($other, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        try {
            $this->read();
            self::fail('Wrong tenant must be hidden');
        } catch (HttpException $error) {
            self::assertSame(404, $error->getStatusCode());
        }
    }

    private function provenance(bool $known = true, bool $test = false): void
    {
        $this->mock(OrderOperationsReadInterface::class, function ($mock) use ($known, $test): void {
            $mock->shouldReceive('forOrders')->andReturn([501 => ['order_id' => 501, 'tenant_id' => $this->tenant->id,
                'vendor_id' => $this->vendor->id, 'is_test' => $test, 'provenance_known' => $known,
                'coverage' => ['owner_proven' => true]]]);
        });
    }

    private function service(): MerchantStatementReconciliationInterface
    {
        return app(MerchantStatementReconciliationInterface::class);
    }

    private function read(string $cutoff = '2026-11-11T00:00:00Z'): array
    {
        return app(MerchantLifecycleStatementReadInterface::class)->forMerchant($this->tenant->id, $this->vendor->id,
            $this->inception, CarbonImmutable::parse($cutoff));
    }
}
