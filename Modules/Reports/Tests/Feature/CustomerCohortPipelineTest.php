<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Models\Admin;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Models\Payment;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Contracts\CommerceReportSnapshotRepositoryInterface;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\Enums\CohortWorkStatus;
use Modules\Reports\App\Jobs\GenerateCustomerCohortSnapshot;
use Modules\Reports\App\Models\CohortReportExport;
use Modules\Reports\App\Models\CohortReportGeneration;
use Modules\Reports\App\Repositories\CohortReportRepository;
use Modules\Reports\App\Services\CohortReportService;
use Modules\Reports\App\Services\Generators\CustomerCohortGenerator;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Contracts\CohortAcquisitionReadInterface;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class CustomerCohortPipelineTest extends TestCase
{
    use RefreshDatabase;

    private array $period = ['period' => 'monthly', 'from' => '2026-09-01', 'to' => '2026-11-30'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:00:00Z'));
        Queue::fake();
        Storage::fake('local');
    }

    public function test_queue_cutoff_is_frozen_replay_safe_and_server_freshness_is_explicit(): void
    {
        [$tenant,$actor] = $this->operator();
        $service = app(CohortReportServiceInterface::class);
        $one = $service->generate($tenant->id, null, 'tenant-api', $actor->id, $this->period);
        $two = $service->generate($tenant->id, null, 'tenant-api', $actor->id, $this->period);
        self::assertSame($one['generation_id'], $two['generation_id']);
        $row = CohortReportGeneration::firstOrFail();
        $this->travelTo(CarbonImmutable::parse('2026-11-20T13:00:00Z'));
        $service->process($row->id);
        $service->process($row->id);
        self::assertSame(1, $row->fresh()->attempts);
        self::assertSame(3, $row->fresh()->status);
        $data = $service->read($tenant->id, null, $this->period);
        self::assertSame('2026-11-19T00:00:00+00:00', $data['as_of']);
        self::assertTrue($data['stale']);
        self::assertSame('new_observation_day', $data['stale_reason']);
    }

    public function test_reconciler_recovers_abandoned_work_and_exhausts_crash_budget(): void
    {
        [$tenant,$actor] = $this->operator();
        $service = app(CohortReportServiceInterface::class);
        $service->generate($tenant->id, null, 'tenant-api', $actor->id, $this->period);
        $row = CohortReportGeneration::firstOrFail();
        DB::table('cohort_report_generations')->where('id', $row->id)->update(['status' => 2, 'attempts' => 1, 'updated_at' => now()->subHour()]);
        $service->repair();
        self::assertSame(1, $row->fresh()->status);
        Queue::assertPushed(GenerateCustomerCohortSnapshot::class, 2);
        DB::table('cohort_report_generations')->where('id', $row->id)->update(['status' => 2, 'attempts' => 3, 'updated_at' => now()->subHour()]);
        $service->repair();
        self::assertSame(4, $row->fresh()->status);
    }

    public function test_failed_aggregation_is_retained_and_bounded_without_broken_snapshot(): void
    {
        [$tenant,$actor] = $this->operator();
        $service = app(CohortReportServiceInterface::class);
        $service->generate($tenant->id, null, 'tenant-api', $actor->id, $this->period);
        $row = CohortReportGeneration::firstOrFail();
        $this->mock(CohortAcquisitionReadInterface::class)->shouldReceive('counts')->times(3)->andThrow(new \RuntimeException('Private failure must never appear in public status.'));
        for ($i = 0; $i < 3; $i++) {
            $service->process($row->id);
            $this->travel(6)->minutes();
        }
        self::assertSame(4, $row->fresh()->status);
        self::assertSame(3, $row->fresh()->attempts);
        self::assertSame(['status' => 'failed'], $service->status($tenant->id, null, $row->public_id));
        self::assertFalse($service->read($tenant->id, null, $this->period)['available']);
    }

    public function test_late_older_generation_never_overwrites_newer_completed_snapshot(): void
    {
        [$tenant,$actor] = $this->operator();
        $service = app(CohortReportServiceInterface::class);
        $service->generate($tenant->id, null, 'tenant-api', $actor->id, $this->period);
        $old = CohortReportGeneration::firstOrFail();
        $this->travelTo(CarbonImmutable::parse('2026-11-20T12:00:00Z'));
        $service->generate($tenant->id, null, 'tenant-api', $actor->id, $this->period);
        $new = CohortReportGeneration::latest('id')->firstOrFail();
        $service->process($new->id);
        $service->process($old->id);
        self::assertSame('2026-11-20T00:00:00+00:00', $service->read($tenant->id, null, $this->period)['as_of']);
    }

    public function test_known_buyer_with_older_unknown_funding_is_not_claimed_as_first_purchase(): void
    {
        [$tenant] = $this->operator();
        $this->travelTo(CarbonImmutable::parse('2026-09-01T10:00:00Z'));
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $legacy = $this->purchase($tenant, $buyer, '2026-09-10T10:00:00Z', true);
        $this->purchase($tenant, $buyer, '2026-10-10T10:00:00Z');
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:00:00Z'));
        $data = app(CustomerCohortGenerator::class)->generate($tenant->id, null, '2026-09-01', '2026-11-30');
        self::assertSame(1, $data['coverage']['unknown_purchase_provenance']);
        self::assertSame(0, array_sum(array_column($data['cohorts'], 'buyers')));
        self::assertSame($buyer->id, $legacy->fresh()->user_id);
    }

    public function test_capture_and_settlement_at_exact_exclusive_midnight_are_not_previous_day_purchases(): void
    {
        [$tenant] = $this->operator();
        $this->travelTo(CarbonImmutable::parse('2026-09-01T10:00:00Z'));
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->purchase($tenant, $buyer, '2026-11-19T00:00:00Z');
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:00:00Z'));
        $generator = app(CustomerCohortGenerator::class);
        self::assertSame(0, $generator->generate($tenant->id, null, '2026-09-01', '2026-11-30')['cohorts'][2]['buyers']);
        $this->travelTo(CarbonImmutable::parse('2026-11-20T10:00:00Z'));
        self::assertSame(1, $generator->generate($tenant->id, null, '2026-09-01', '2026-11-30')['cohorts'][2]['buyers']);
    }

    public function test_admin_scope_filter_is_query_only_and_global_report_does_not_require_tenant_context(): void
    {
        [$tenant] = $this->operator();
        app(TenantContextInterface::class)->end();
        $admin = Admin::factory()->superAdmin()->create();
        $this->actingAs($admin, 'admin-api');
        $base = '/api/admin/v1/reports/customer-cohorts';
        $query = '?period=monthly&from=2026-09-01&to=2026-11-30';
        $this->getJson($base.$query)->assertOk()->assertJsonPath('data.available', false);
        $id = $this->postJson($base.'/generate?tenantId='.$tenant->id, $this->period)->assertStatus(202)->json('data.generation_id');
        $row = CohortReportGeneration::where('public_id', $id)->firstOrFail();
        app(CohortReportServiceInterface::class)->process($row->id);
        $this->getJson($base.$query.'&tenantId='.$tenant->id)->assertOk()->assertJsonPath('data.available', true);
        $this->getJson($base.$query)->assertOk()->assertJsonPath('data.available', false);
        $this->postJson($base.'/generate', $this->period + ['tenant_id' => $tenant->id])->assertUnprocessable();
    }

    public function test_unobserved_legacy_relationship_is_coverage_not_fabricated_acquisition(): void
    {
        [$tenant] = $this->operator();
        $this->travelTo(CarbonImmutable::parse('2026-09-02T10:00:00Z'));
        $buyer = User::factory()->create(['tenant_id' => null]);
        TenantCustomer::withoutEvents(fn () => TenantCustomer::create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]));
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:00:00Z'));
        $result = app(CustomerCohortGenerator::class)->generate($tenant->id, null, '2026-09-01', '2026-11-30');
        self::assertSame(0, $result['acquisition']['relationships']['count']);
        self::assertSame(1, $result['coverage']['unknown_relationships']);
        self::assertSame(0, DB::table('customer_relationship_facts')->where('tenant_id', $tenant->id)->count());
    }

    public function test_rejected_completion_cannot_publish_a_snapshot_or_orphan_a_private_export(): void
    {
        [$tenant, $actor] = $this->operator();
        $service = app(CohortReportServiceInterface::class);
        $service->generate($tenant->id, null, 'tenant-api', $actor->id, $this->period);
        $generation = CohortReportGeneration::sole();
        $veto = true;
        CohortReportGeneration::saving(static function ($row) use (&$veto): bool {
            return ! $veto || $row->status !== CohortWorkStatus::READY->value;
        });
        $service->process($generation->id);
        self::assertSame(CohortWorkStatus::QUEUED->value, $generation->fresh()->status);
        self::assertFalse($service->read($tenant->id, null, $this->period)['available']);

        $veto = false;
        $this->travel(6)->minutes();
        $service->process($generation->id);
        $id = $service->export($tenant->id, null, 'tenant-api', $actor->id, $this->period)['job_id'];
        $export = CohortReportExport::where('public_id', $id)->sole();
        CohortReportExport::saving(static fn ($row): bool => $row->status !== CohortWorkStatus::READY->value);
        $service->processExport($export->id);
        self::assertSame(CohortWorkStatus::QUEUED->value, $export->fresh()->status);
        self::assertNull($export->fresh()->path);
        Storage::disk('local')->assertMissing('cohort-reports/'.$id.'-1.json');
    }

    public function test_stale_export_worker_removes_only_its_unaccepted_attempt_file(): void
    {
        [$tenant,$actor] = $this->operator();
        $service = app(CohortReportServiceInterface::class);
        $service->generate($tenant->id, null, 'tenant-api', $actor->id, $this->period);
        $service->process(CohortReportGeneration::firstOrFail()->id);
        $id = $service->export($tenant->id, null, 'tenant-api', $actor->id, $this->period)['job_id'];
        $row = CohortReportExport::where('public_id', $id)->firstOrFail();
        $reports = app(ReportServiceInterface::class);
        $snapshot = $reports->read('customer-cohorts', $tenant->id, null, 'monthly', $this->period['from'], $this->period['to']);
        $proxy = \Mockery::mock(ReportServiceInterface::class);
        $proxy->shouldReceive('read')->once()->andReturnUsing(function () use ($row, $snapshot) {
            $row->update(['status' => 1, 'attempts' => 2]);

            return $snapshot;
        });
        $worker = new CohortReportService(app(CommerceReportSnapshotRepositoryInterface::class), app(CohortReportRepository::class), $proxy, app(TenantContextInterface::class));
        Storage::disk('local')->put('unrelated-private.json', 'preserve');
        $worker->processExport($row->id);
        Storage::disk('local')->assertMissing('cohort-reports/'.$id.'-1.json');
        Storage::disk('local')->assertExists('unrelated-private.json');
        self::assertNull($row->fresh()->path);
        self::assertSame(2, $row->fresh()->attempts);
    }

    public function test_export_cleanup_preserves_an_already_accepted_path_then_expires_it_privately(): void
    {
        [$tenant,$actor] = $this->operator();
        $service = app(CohortReportServiceInterface::class);
        $service->generate($tenant->id, null, 'tenant-api', $actor->id, $this->period);
        $service->process(CohortReportGeneration::firstOrFail()->id);
        $id = $service->export($tenant->id, null, 'tenant-api', $actor->id, $this->period)['job_id'];
        $row = CohortReportExport::where('public_id', $id)->firstOrFail();
        $path = 'cohort-reports/'.$id.'-1.json';
        $reports = app(ReportServiceInterface::class);
        $snapshot = $reports->read('customer-cohorts', $tenant->id, null, 'monthly', $this->period['from'], $this->period['to']);
        $proxy = \Mockery::mock(ReportServiceInterface::class);
        $proxy->shouldReceive('read')->once()->andReturnUsing(function () use ($row, $snapshot, $path) {
            $row->update(['status' => 3, 'attempts' => 1, 'path' => $path]);

            return $snapshot;
        });
        $worker = new CohortReportService(app(CommerceReportSnapshotRepositoryInterface::class), app(CohortReportRepository::class), $proxy, app(TenantContextInterface::class));
        $worker->processExport($row->id);
        Storage::disk('local')->assertExists($path);
        self::assertSame(['status' => 'ready'], $service->exportStatus($id, 'tenant-api', $actor->id));
        $this->travel(25)->hours();
        $service->repair();
        Storage::disk('local')->assertMissing($path);
        self::assertNull($row->fresh()->path);
    }

    public function test_download_cache_control_stays_private_after_binary_response_construction(): void
    {
        [$tenant, $actor] = $this->operator();
        $service = app(CohortReportServiceInterface::class);
        $service->generate($tenant->id, null, 'tenant-api', $actor->id, $this->period);
        $service->process(CohortReportGeneration::firstOrFail()->id);
        $id = $service->export($tenant->id, null, 'tenant-api', $actor->id, $this->period)['job_id'];
        $service->processExport(CohortReportExport::where('public_id', $id)->firstOrFail()->id);

        $this->actingAs($actor, 'tenant-api');
        $response = $this->get('/api/tenant/v1/reports/exports/'.$id.'/download')->assertOk();
        $headers = $response->baseResponse->headers;
        $this->assertTrue($headers->hasCacheControlDirective('private'));
        $this->assertTrue($headers->hasCacheControlDirective('no-store'));
        $this->assertFalse($headers->hasCacheControlDirective('public'));
    }

    public function test_later_backdated_physical_test_proof_cannot_rewrite_an_earlier_cohort_cutoff(): void
    {
        [$tenant] = $this->operator();
        $this->travelTo(CarbonImmutable::parse('2026-09-01T10:00:00Z'));
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $order = $this->purchase($tenant, $buyer, '2026-09-10T10:00:00Z');
        $this->travelTo(CarbonImmutable::parse('2026-11-20T10:00:00Z'));
        DB::table('order_status_history')->insert(['tenant_id' => $tenant->id, 'order_id' => $order->id,
            'to_status' => 'shipped', 'is_test' => 1, 'occurred_at' => '2026-09-11 10:00:00', 'created_at' => now()]);
        $generator = app(CustomerCohortGenerator::class);

        $past = $generator->generateAt($tenant->id, null, $this->period['from'], $this->period['to'], CarbonImmutable::parse('2026-11-19T00:00:00Z'));
        $later = $generator->generateAt($tenant->id, null, $this->period['from'], $this->period['to'], CarbonImmutable::parse('2026-11-21T00:00:00Z'));

        $this->assertSame(1, $past['cohorts'][0]['buyers']);
        $this->assertSame(0, $past['coverage']['test_excluded']);
        $this->assertSame(0, $later['cohorts'][0]['buyers']);
        $this->assertSame(1, $later['coverage']['test_excluded']);
    }

    private function purchase(Tenant $tenant, User $buyer, string $at, bool $legacyFunding = false): Order
    {
        $this->travelTo(CarbonImmutable::parse($at));
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'invoice_id' => null, 'currency_id' => 1, 'grand_total' => '100.00', 'subtotal' => '100.00', 'tax_total' => '0.00', 'shipping_total' => '0.00']);
        $capture = fn () => Payment::factory()->paid()->create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'invoice_id' => null, 'currency_id' => 1, 'amount' => '100.00', 'provider_transaction_id' => 'retained-'.$order->id, 'metadata' => ['is_test' => false]]);
        $legacyFunding ? Payment::withoutEvents($capture) : $capture();
        $order->forceFill(['payment_status' => OrderPaymentStatus::PAID, 'settlement_completed_at' => now(), 'settlement_review_at' => null])->save();

        return $order;
    }

    private function operator(): array
    {
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);

        return [$tenant, $actor];
    }
}
