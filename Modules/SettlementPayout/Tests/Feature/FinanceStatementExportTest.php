<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Models\Admin;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Contracts\StatementExportServiceInterface;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Enums\StatementExportStatus;
use Modules\SettlementPayout\App\Jobs\ExportFinanceStatement;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Models\SettlementLine;
use Modules\SettlementPayout\App\Models\StatementExport;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

final class FinanceStatementExportTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Vendor $vendor;

    private Currency $currency;

    private StatementExportServiceInterface $exports;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-20T00:00:00Z'));
        Storage::fake('local');
        Queue::fake([ExportFinanceStatement::class]);
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create();
        $this->currency = Currency::factory()->create();
        $this->approveWorkspace($this->tenant, $this->vendor);
        $this->exports = app(StatementExportServiceInterface::class);
    }

    public function test_settlement_csv_uses_closed_posting_clock_and_payouts_and_carries_once(): void
    {
        $previous = $this->statement('2026-11-01 00:00:00', '100.00');
        $next = $this->statement('2026-11-07 00:00:00', '-20.50', $previous->id);
        $this->statement('2026-11-12 00:00:00', '999.00');
        $this->statement('2026-11-09 00:00:00', '999.00', currencyId: Currency::factory()->create()->id);
        $payout = Payout::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'settlement_id' => $next->id, 'currency_id' => $this->currency->id, 'amount' => '50.00',
            'status' => PayoutStatus::PAID, 'transferred_at' => '2026-11-11 00:00:00', 'vendor_payout_account_id' => null]);

        $this->signInTenant();
        $base = '/api/tenant/v1/settlements';
        $id = $this->requestExport($base, ['vendor_id' => $this->vendor->id]);
        $url = $base.'/exports/'.$id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'queued');
        $this->get($url.'/download')->assertNotFound();
        Queue::assertPushedOn('exports', ExportFinanceStatement::class);
        $this->exports->process($id);
        $this->exports->process($id);
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.download_url', $url.'/download');
        $this->get($url.'/download')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertDownload('settlements-statement.csv');

        $rows = $this->csv($id);
        self::assertSame(['opening_balance', 'statement', 'sale', 'carry_forward', 'payout', 'closing_balance'], array_column($rows, 'kind'));
        self::assertSame('100.00', $rows[0]['balance']);
        self::assertSame('2026-11-07T00:00:00+00:00', $rows[2]['posted_at_utc']);
        self::assertSame('2026-11-02T00:00:00+00:00', $rows[2]['effective_at_utc']);
        self::assertSame('debit', $rows[2]['direction']);
        self::assertSame('-20.50', $rows[2]['amount']);
        self::assertSame('0.00', $rows[3]['amount']);
        self::assertSame('100.00', $rows[3]['source_amount']);
        self::assertSame((string) $previous->id, $rows[3]['source_settlement_id']);
        self::assertSame((string) $payout->id, $rows[4]['payout_id']);
        self::assertSame('29.50', $rows[5]['balance']);
        self::assertSame(1, StatementExport::where('public_id', $id)->firstOrFail()->attempts);
        $this->getJson('/api/tenant/v1/settlements/'.$next->id.'/lines?lineType=8')->assertOk()
            ->assertJsonPath('data.data.0.amount', '100.00')->assertJsonPath('data.pagination.total', 1);
    }

    public function test_commission_csv_uses_recognition_time_and_private_scope(): void
    {
        OrderItemCommission::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id, 'order_id' => 1001, 'order_item_id' => 3001,
            'status' => CommissionStatus::AVAILABLE, 'available_at' => '2026-11-01 00:00:00']);
        $inside = OrderItemCommission::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id, 'order_id' => 1002, 'order_item_id' => 3002, 'commission_amount' => '22.00',
            'status' => CommissionStatus::SETTLED, 'available_at' => '2026-11-07 00:00:00', 'settled_at' => '2026-11-17 00:00:00']);
        $later = OrderItemCommission::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id, 'order_id' => 1003, 'order_item_id' => 3003, 'commission_amount' => '4.00',
            'status' => CommissionStatus::AVAILABLE, 'available_at' => '2026-11-09 00:00:00']);
        $adjustment = CommissionAdjustment::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id, 'amount' => '5.50', 'created_at' => '2026-11-08 00:00:00']);
        $scope = ['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id];
        $settled = Settlement::factory()->create($scope);
        $line = SettlementLine::factory()->create($scope + ['settlement_id' => $settled->id, 'source_type' => 'commission',
            'source_id' => $inside->id, 'source_event_key' => SourceEventKeyBuilder::forCommission($this->tenant->id, $inside->id), 'amount' => '-22.00']);
        $settled->update(['closed_at' => '2026-11-17 00:00:00', 'status' => SettlementStatus::CLOSED]);
        $actor = VendorAdmin::factory()->forVendor($this->vendor->id)->create();
        $this->actingAs($actor, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $base = '/api/vendor/v1/commissions';
        $id = $this->requestExport($base, ['tenant_id' => 999, 'vendor_id' => 999]);
        $this->exports->process($id);
        $this->getJson($base.'/exports/'.$id)->assertOk()->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.requested_at', '2026-11-20T00:00:00+00:00')
            ->assertJsonPath('data.completed_at', '2026-11-20T00:00:00+00:00');
        $rows = $this->csv($id);
        self::assertSame(['opening_balance', 'commission', 'manual_adjustment', 'commission', 'closing_balance'], array_column($rows, 'kind'));
        self::assertSame('-10.00', $rows[0]['balance']);
        self::assertSame((string) $inside->id, $rows[1]['commission_id']);
        self::assertSame((string) $settled->id, $rows[1]['settlement_id']);
        self::assertSame((string) $line->id, $rows[1]['line_id']);
        self::assertSame((string) $inside->order_id, $rows[1]['order_id']);
        self::assertSame('-22.00', $rows[1]['amount']);
        self::assertSame('-32.00', $rows[1]['balance']);
        self::assertSame((string) $adjustment->id, $rows[2]['adjustment_id']);
        self::assertSame('-26.50', $rows[2]['balance']);
        self::assertSame((string) $later->id, $rows[3]['commission_id']);
        self::assertSame('-30.50', $rows[4]['balance']);

        $otherTenant = Tenant::factory()->create();
        $this->approveWorkspace($otherTenant, $this->vendor);
        $this->withHeader('X-Tenant-ID', (string) $otherTenant->id)->get($base.'/exports/'.$id.'/download')->assertNotFound();
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/settlements/exports/'.$id)->assertNotFound();
        $otherActor = VendorAdmin::factory()->forVendor($this->vendor->id)->create();
        $this->actingAs($otherActor, 'vendor-api')->getJson($base.'/exports/'.$id)->assertNotFound();
        $this->actingAs($actor, 'vendor-api');
        DB::table('tenant_vendors')->where('tenant_id', $this->tenant->id)->where('vendor_id', $this->vendor->id)->update(['status' => 3]);
        $this->get($base.'/exports/'.$id.'/download')->assertNotFound();
        $this->travel(1)->days();
        $this->exports->repair();
        Storage::disk('local')->assertMissing('finance-statements/'.$id.'-1.csv');
        $this->assertDatabaseMissing('finance_statement_exports', ['public_id' => $id]);
    }

    public function test_job_rechecks_permissions_and_maintenance_redispatches_lost_request(): void
    {
        $base = '/api/admin/v1/commissions';
        $this->postJson($base.'/export', [])->assertUnauthorized();
        $this->actingAs(Admin::factory()->withPermissions(['commission.show'])->create(), 'admin-api');
        $this->postJson($base.'/export', [])->assertForbidden();
        $actor = Admin::factory()->withPermissions(['commission.report'])->create();
        $this->actingAs($actor, 'admin-api');
        $this->postJson($base.'/export', ['from' => '2026-11-07', 'to' => '2026-11-07'])->assertUnprocessable()
            ->assertJsonValidationErrors(['to', 'currency_id', 'tenant_id', 'vendor_id']);
        $id = $this->requestExport($base, ['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id]);
        $this->travel(2)->minutes();
        $this->exports->repair();
        Queue::assertPushed(ExportFinanceStatement::class, 2);
        $actor->update(['is_active' => 0]);
        $this->exports->process($id);
        $this->assertDatabaseHas('finance_statement_exports', ['public_id' => $id, 'status' => StatementExportStatus::FAILED->value,
            'failure_reason' => 'access_revoked']);
        Storage::disk('local')->assertMissing('finance-statements/'.$id.'-1.csv');
    }

    public function test_stalled_attempt_is_recovered_and_its_files_expire(): void
    {
        $this->signInTenant();
        $base = '/api/tenant/v1/settlements';
        $id = $this->requestExport($base, ['vendor_id' => $this->vendor->id]);
        $row = StatementExport::where('public_id', $id)->firstOrFail();
        $row->update(['status' => StatementExportStatus::PROCESSING, 'attempts' => 1]);
        Storage::disk('local')->put('finance-statements/'.$id.'-1.csv', 'unpublished');
        Storage::disk('local')->put('finance-statements/'.$id.'-1.csv.part', 'stalled');

        $this->travel(16)->minutes();
        $this->exports->repair();
        self::assertSame(StatementExportStatus::QUEUED, $row->fresh()->status);
        $this->travel(2)->minutes();
        $this->exports->repair();
        Queue::assertPushed(ExportFinanceStatement::class, 2);
        $this->exports->process($id);
        self::assertSame(2, $row->fresh()->attempts);
        Storage::disk('local')->assertExists('finance-statements/'.$id.'-2.csv');
        $download = $this->get($base.'/exports/'.$id.'/download')->assertOk()->baseResponse;
        self::assertStringEndsWith($id.'-2.csv', $download->getFile()->getFilename());

        $this->travel(1)->days();
        $this->getJson($base.'/exports/'.$id)->assertNotFound();
        $this->exports->repair();
        Storage::disk('local')->assertDirectoryEmpty('finance-statements');
    }

    public function test_undated_legacy_statement_surfaces_incomplete_ledger(): void
    {
        $previous = $this->statement('2026-11-01 00:00:00', '100.00');
        DB::table('settlements')->where('id', $previous->id)->update(['closed_at' => null]);
        $this->signInTenant();
        $base = '/api/tenant/v1/settlements';
        $id = $this->requestExport($base, ['vendor_id' => $this->vendor->id]);
        $this->exports->process($id);
        $this->getJson($base.'/exports/'.$id)->assertOk()->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.reason', 'ledger_incomplete')->assertJsonMissingPath('data.download_url');
        $this->get($base.'/exports/'.$id.'/download')->assertNotFound();
    }

    public function test_paid_transfer_with_a_conflicting_currency_surfaces_incomplete_ledger(): void
    {
        $statement = $this->statement('2026-11-07 00:00:00', '100.00');
        Payout::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'settlement_id' => $statement->id, 'currency_id' => Currency::factory()->create()->id, 'amount' => '50.00',
            'status' => PayoutStatus::PAID, 'transferred_at' => '2026-11-11 00:00:00', 'vendor_payout_account_id' => null]);
        $this->signInTenant();
        $base = '/api/tenant/v1/settlements';
        $id = $this->requestExport($base, ['vendor_id' => $this->vendor->id]);
        $this->exports->process($id);
        $this->getJson($base.'/exports/'.$id)->assertOk()->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.reason', 'ledger_incomplete');
        Storage::disk('local')->assertMissing('finance-statements/'.$id.'-1.csv');
    }

    public function test_closed_statement_with_no_lines_and_a_nonzero_total_surfaces_incomplete_ledger(): void
    {
        Settlement::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id, 'net_amount' => '100.00', 'status' => SettlementStatus::CLOSED,
            'closed_at' => '2026-11-08 00:00:00']);
        $this->signInTenant();
        $base = '/api/tenant/v1/settlements';
        $id = $this->requestExport($base, ['vendor_id' => $this->vendor->id]);
        $this->exports->process($id);
        $this->getJson($base.'/exports/'.$id)->assertOk()->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.reason', 'ledger_incomplete');
        Storage::disk('local')->assertMissing('finance-statements/'.$id.'-1.csv');
    }

    public function test_multiple_statements_closed_at_the_same_instant_reconcile_in_order(): void
    {
        $first = $this->statement('2026-11-07 00:00:00', '50.00', periodEnd: '2026-11-05 00:00:00');
        $second = $this->statement('2026-11-07 00:00:00', '19.00');
        $this->signInTenant();
        $base = '/api/tenant/v1/settlements';
        $id = $this->requestExport($base, ['vendor_id' => $this->vendor->id]);
        $this->exports->process($id);
        $this->getJson($base.'/exports/'.$id)->assertOk()->assertJsonPath('data.status', 'ready');
        $rows = $this->csv($id);
        self::assertSame(['', (string) $first->id, (string) $first->id, (string) $second->id, (string) $second->id, ''],
            array_column($rows, 'settlement_id'));
        self::assertSame('69.00', $rows[5]['balance']);
    }

    private function requestExport(string $base, array $scope): string
    {
        return $this->postJson($base.'/export', $scope + ['currency_id' => $this->currency->id,
            'from' => '2026-11-07T02:00:00+02:00', 'to' => '2026-11-12'])->assertAccepted()
            ->assertJsonPath('data.status', 'queued')->json('data.job_id');
    }

    private function approveWorkspace(Tenant $tenant, Vendor $vendor): void
    {
        DB::table('tenant_vendors')->insert(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2,
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function signInTenant(): void
    {
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->actingAs($actor, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
    }

    private function statement(string $close, string $amount, ?int $carry = null, ?int $currencyId = null, ?string $periodEnd = null): Settlement
    {
        $scope = ['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => $currencyId ?? $this->currency->id];
        $periodEnd ??= $close;
        $periodStart = Carbon::parse($periodEnd, 'UTC')->subDay();
        $statement = Settlement::factory()->create($scope + ['period_start' => $periodStart, 'period_end' => $periodEnd]);
        SettlementLine::factory()->create($scope + ['settlement_id' => $statement->id, 'source_type' => 'sale', 'amount' => $amount,
            'line_type' => SettlementLineType::SALE, 'effective_at' => '2026-11-03 00:00:00',
            'metadata' => ['source_effective_at' => '2026-11-02 00:00:00']]);
        if ($carry !== null) {
            SettlementLine::factory()->create($scope + ['settlement_id' => $statement->id, 'source_type' => 'carry_forward', 'source_id' => $carry,
                'source_event_key' => SourceEventKeyBuilder::forCarryForward($this->tenant->id, $carry), 'amount' => '100.00',
                'line_type' => SettlementLineType::CARRY_FORWARD]);
        }
        $statement->update(['closed_at' => $close, 'status' => SettlementStatus::CLOSED, 'net_amount' => $carry === null ? $amount : bcadd($amount, '100.00', 2)]);

        return $statement;
    }

    private function csv(string $id): array
    {
        $path = Storage::disk('local')->path('finance-statements/'.$id.'-1.csv');
        self::assertFileExists($path);
        $stream = fopen($path, 'rb');
        $columns = fgetcsv($stream, escape: '');
        $rows = [];
        while (($row = fgetcsv($stream, escape: '')) !== false) {
            $rows[] = array_combine($columns, $row);
        }
        fclose($stream);

        return $rows;
    }
}
