<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Models\Admin;
use Modules\Reports\App\Contracts\MerchantLifecycleAggregateInterface;
use Modules\Reports\App\Contracts\MerchantLifecycleReportServiceInterface;
use Modules\Reports\App\Jobs\ExportMerchantLifecycle;
use Modules\Reports\App\Jobs\GenerateMerchantLifecycle;
use Modules\Reports\App\Models\MerchantLifecycleExport;
use Modules\Reports\App\Models\MerchantLifecycleGeneration;
use Modules\Reports\App\Support\MerchantLifecycleAccumulator;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class MerchantLifecyclePipelineTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/tenant/v1/reports/merchant-lifecycle';

    private Tenant $tenant;

    private TenantAdmin $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:00:00Z'));
        $this->tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $this->operator = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        Queue::fake([GenerateMerchantLifecycle::class, ExportMerchantLifecycle::class]);
        Storage::fake('local');
    }

    public function test_read_requires_authentication_permission_and_never_runs_aggregate(): void
    {
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldNotReceive('generateAt');
        $this->getJson(self::BASE)->assertUnauthorized();
        $restricted = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->actingAs($restricted, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->getJson(self::BASE)->assertForbidden();
        $this->asOperator();
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.reason', 'not_generated');
    }

    public function test_operation_window_is_daily_bounded_and_body_cannot_choose_scope(): void
    {
        $this->asOperator();
        foreach ([['from_month' => '2026-12', 'to_month' => '2026-12'], ['from_month' => '2025-10', 'to_month' => '2026-11'],
            ['from_month' => '2026-11', 'to_month' => '2026-10'], ['from_month' => '2026-13', 'to_month' => '2026-11'],
            ['tenant_id' => 99], ['tenantId' => 99]] as $invalid) {
            $this->postJson(self::BASE.'/generate', $invalid)->assertUnprocessable()->assertJsonStructure(['errors', 'statusCode', 'message']);
        }
        $this->postJson(self::BASE.'/generate', [])->assertStatus(202);
        $row = MerchantLifecycleGeneration::firstOrFail();
        self::assertSame('2025-12-01', $row->period_start);
        self::assertSame('2026-11-30', $row->period_end);
        self::assertSame('2026-11-19T00:00:00+00:00', $row->as_of->toIso8601String());
    }

    public function test_generation_is_durable_idempotent_queued_and_frozen_before_lightweight_read(): void
    {
        $this->asOperator();
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldReceive('generateAt')->once()
            ->with($this->tenant->id, null, '2026-08-01', '2026-10-31', '2026-11-19 00:00:00')->andReturn($this->data(1));
        $id = $this->queueGeneration();
        self::assertSame($id, $this->queueGeneration());
        self::assertSame(1, MerchantLifecycleGeneration::count());
        $this->getJson(self::BASE.'?from_month=2026-08&to_month=2026-10')->assertJsonPath('data.available', false);
        $job = Queue::pushed(GenerateMerchantLifecycle::class)->first();
        self::assertIsInt($job->generationId);
        $job->handle($this->service());
        $job->handle($this->service());
        $this->getJson(self::BASE.'/generations/'.$id)->assertJsonPath('data.status', 'ready');
        $this->getJson(self::BASE.'?from_month=2026-08&to_month=2026-10')->assertOk()
            ->assertJsonPath('data.data.businesses.count', 1)->assertJsonPath('data.stale', false);
        self::assertSame(1, MerchantLifecycleGeneration::first()->attempts);
    }

    public function test_broker_failure_keeps_work_repairable_without_resetting_observation(): void
    {
        $this->asOperator();
        $original = app(Dispatcher::class);
        $this->mock(Dispatcher::class)->shouldReceive('dispatch')->andThrow(new \RuntimeException('controlled broker loss'));
        $id = $this->queueGeneration();
        self::assertSame(0, MerchantLifecycleGeneration::first()->attempts);
        $this->app->instance(Dispatcher::class, $original);
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldReceive('generateAt')->once()->andReturn($this->data(1));
        $this->service()->repair();
        $job = Queue::pushed(GenerateMerchantLifecycle::class)->first();
        $job->handle($this->service());
        $this->getJson(self::BASE.'/generations/'.$id)->assertJsonPath('data.status', 'ready');
    }

    public function test_failures_exhaust_three_attempts_without_operator_budget_reset(): void
    {
        $this->asOperator();
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldReceive('generateAt')->times(3)->andThrow(new \RuntimeException('controlled source failure'));
        $id = $this->queueGeneration();
        $row = MerchantLifecycleGeneration::firstOrFail();
        for ($i = 0; $i < 4; $i++) {
            $this->service()->process((int) $row->id);
            $this->travel(5)->minutes();
        }
        self::assertSame(3, $row->fresh()->attempts);
        $this->getJson(self::BASE.'/generations/'.$id)->assertJsonPath('data.status', 'failed');
        $this->postJson(self::BASE.'/generate', $this->period())->assertStatus(202)->assertJsonPath('data.status', 'failed');
        self::assertSame(1, MerchantLifecycleGeneration::count());
    }

    public function test_reclaimed_lease_cannot_publish_stale_worker_data(): void
    {
        $this->asOperator();
        $this->queueGeneration();
        $row = MerchantLifecycleGeneration::firstOrFail();
        $calls = 0;
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldReceive('generateAt')->twice()->andReturnUsing(function () use (&$calls, $row): array {
            if (++$calls === 1) {
                DB::table('merchant_lifecycle_generations')->where('id', $row->id)->update(['status' => 1]);
                $this->service()->process((int) $row->id);

                return $this->data(1);
            }

            return $this->data(2);
        });
        $this->service()->process((int) $row->id);
        self::assertSame(2, $row->fresh()->attempts);
        $this->getJson(self::BASE.'?from_month=2026-08&to_month=2026-10')->assertJsonPath('data.data.businesses.count', 2);
    }

    public function test_late_older_cutoff_cannot_replace_a_newer_published_snapshot(): void
    {
        $this->asOperator();
        $this->queueGeneration();
        $old = MerchantLifecycleGeneration::firstOrFail();
        $this->travel(1)->days();
        $this->queueGeneration();
        $new = MerchantLifecycleGeneration::latest('id')->firstOrFail();
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldReceive('generateAt')->twice()->andReturn($this->data(2), $this->data(1));
        $this->service()->process((int) $new->id);
        $this->service()->process((int) $old->id);
        $this->getJson(self::BASE.'?from_month=2026-08&to_month=2026-10')->assertJsonPath('data.as_of', '2026-11-20T00:00:00+00:00')
            ->assertJsonPath('data.data.businesses.count', 2);
    }

    public function test_exports_are_queued_private_scoped_and_expire_after_twenty_four_hours(): void
    {
        $this->asOperator();
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldReceive('generateAt')->once()->andReturn($this->data(1));
        $this->queueGeneration();
        Queue::pushed(GenerateMerchantLifecycle::class)->first()->handle($this->service());
        $id = $this->postJson(self::BASE.'/export', $this->period())->assertStatus(202)->json('data.job_id');
        $this->getJson(self::BASE.'/exports/'.$id)->assertJsonPath('data.status', 'queued');
        Queue::pushed(ExportMerchantLifecycle::class)->first()->handle($this->service());
        $this->getJson(self::BASE.'/exports/'.$id)->assertJsonPath('data.status', 'ready');
        Storage::disk('local')->put('merchant-lifecycle/'.$id.'-2.json', 'controlled unacknowledged attempt');
        Storage::disk('local')->put('merchant-lifecycle/'.$id.'-3.json', 'controlled abandoned attempt');
        Storage::disk('local')->put('another-feature/keep.json', 'unrelated private file');
        $this->getJson(self::BASE.'/exports/'.$id.'/download')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $other = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $this->operator->role_id]);
        $this->actingAs($other, 'tenant-api');
        $this->getJson(self::BASE.'/exports/'.$id)->assertNotFound();
        $this->getJson(self::BASE.'/exports/'.$id.'/download')->assertNotFound();
        $this->asOperator();
        $this->travel(1)->days();
        $this->getJson(self::BASE.'/exports/'.$id.'/download')->assertNotFound();
        $this->service()->repair();
        self::assertSame([], Storage::disk('local')->allFiles('merchant-lifecycle'));
        self::assertTrue(Storage::disk('local')->exists('another-feature/keep.json'));
    }

    public function test_foreign_store_cannot_inspect_generation_and_blocked_issuer_cannot_publish(): void
    {
        $this->asOperator();
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldNotReceive('generateAt');
        $id = $this->queueGeneration();
        $this->operator->update(['blocked' => 1]);
        Queue::pushed(GenerateMerchantLifecycle::class)->first()->handle($this->service());
        self::assertSame(1, MerchantLifecycleGeneration::first()->status);
        $other = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($other, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $role = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => 1]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $other->id, 'role_id' => $role->id]);
        $this->actingAs($actor, 'tenant-api')->withHeader('X-Tenant-ID', (string) $other->id);
        $this->getJson(self::BASE.'/generations/'.$id)->assertNotFound();
    }

    public function test_deleted_store_loses_access_but_retains_private_file_expiry_metadata(): void
    {
        $this->asOperator();
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldReceive('generateAt')->once()->andReturn($this->data(1));
        $this->queueGeneration();
        Queue::pushed(GenerateMerchantLifecycle::class)->first()->handle($this->service());
        $id = $this->postJson(self::BASE.'/export', $this->period())->assertStatus(202)->json('data.job_id');
        Queue::pushed(ExportMerchantLifecycle::class)->first()->handle($this->service());
        $this->tenant->delete();
        self::assertSame(1, MerchantLifecycleExport::where('public_id', $id)->count());
        try {
            $this->service()->download((int) $this->tenant->id, null, 'tenant-api', (int) $this->operator->id, $id);
            self::fail('Removed owner must not download retained export data.');
        } catch (HttpException $e) {
            self::assertSame(404, $e->getStatusCode());
        }
        $this->travel(1)->days();
        $this->service()->repair();
        self::assertSame([], Storage::disk('local')->allFiles('merchant-lifecycle'));
        self::assertNotNull(MerchantLifecycleExport::first()->files_cleaned_at);
    }

    public function test_private_file_cleanup_failure_does_not_block_unrelated_generation_repair(): void
    {
        $this->asOperator();
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldReceive('generateAt')->once()->andReturn($this->data(1));
        $this->queueGeneration();
        Queue::pushed(GenerateMerchantLifecycle::class)->first()->handle($this->service());
        $this->postJson(self::BASE.'/export', $this->period())->assertStatus(202);
        $this->travel(1)->days();
        $this->queueGeneration();
        $before = Queue::pushed(GenerateMerchantLifecycle::class)->count();
        $filesystem = Storage::getFacadeRoot();
        Storage::shouldReceive('disk')->with('local')->andThrow(new \RuntimeException('controlled filesystem outage'));
        try {
            $this->service()->repair();
        } finally {
            Storage::swap($filesystem);
        }
        self::assertSame($before + 1, Queue::pushed(GenerateMerchantLifecycle::class)->count());
    }

    public function test_admin_global_and_store_query_scopes_remain_distinct(): void
    {
        app(TenantContextInterface::class)->end();
        $actor = Admin::factory()->superAdmin()->create();
        $this->actingAs($actor, 'admin-api');
        $base = '/api/admin/v1/reports/merchant-lifecycle';
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldReceive('generateAt')->once()
            ->with($this->tenant->id, null, '2026-08-01', '2026-10-31', '2026-11-19 00:00:00')->andReturn($this->data(1));
        $this->postJson($base.'/generate?tenantId='.$this->tenant->id, $this->period())->assertStatus(202);
        Queue::pushed(GenerateMerchantLifecycle::class)->first()->handle($this->service());
        $query = '?from_month=2026-08&to_month=2026-10';
        $this->getJson($base.$query.'&tenantId='.$this->tenant->id)->assertJsonPath('data.available', true);
        $this->getJson($base.$query)->assertJsonPath('data.available', false);
        $this->postJson($base.'/generate', $this->period() + ['tenantId' => $this->tenant->id])->assertUnprocessable();
    }

    public function test_vendor_generation_and_private_export_recheck_current_workspace_approval(): void
    {
        $vendor = Vendor::factory()->create();
        DB::table('tenant_vendors')->insert(['tenant_id' => $this->tenant->id, 'vendor_id' => $vendor->id,
            'status' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $actor = VendorAdmin::factory()->forVendor($vendor->id)->create();
        $this->actingAs($actor, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $base = '/api/vendor/v1/reports/merchant-lifecycle';
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldReceive('generateAt')->once()
            ->with($this->tenant->id, $vendor->id, '2026-08-01', '2026-10-31', '2026-11-19 00:00:00')->andReturn((new MerchantLifecycleAccumulator(true, CarbonImmutable::parse('2026-11-19T00:00:00Z')))->result());
        $this->postJson($base.'/generate', $this->period())->assertStatus(202);
        Queue::pushed(GenerateMerchantLifecycle::class)->first()->handle($this->service());
        $id = $this->postJson($base.'/export', $this->period())->assertStatus(202)->json('data.job_id');
        Queue::pushed(ExportMerchantLifecycle::class)->first()->handle($this->service());
        $this->getJson($base.'/exports/'.$id.'/download')->assertOk();
        DB::table('tenant_vendors')->where(['tenant_id' => $this->tenant->id, 'vendor_id' => $vendor->id])->update(['status' => 3]);
        $this->getJson($base.'/exports/'.$id)->assertNotFound();
        $this->getJson($base.'/exports/'.$id.'/download')->assertNotFound();
        $this->getJson($base.'?from_month=2026-08&to_month=2026-10')->assertNotFound();
    }

    public function test_duplicate_export_requests_share_one_budget_and_next_day_never_revives_the_old_private_link(): void
    {
        $this->asOperator();
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldReceive('generateAt')->once()->andReturn($this->data(1));
        $this->queueGeneration();
        Queue::pushed(GenerateMerchantLifecycle::class)->first()->handle($this->service());
        $id = $this->postJson(self::BASE.'/export', $this->period())->assertStatus(202)->json('data.job_id');
        self::assertSame($id, $this->postJson(self::BASE.'/export', $this->period())->assertStatus(202)->json('data.job_id'));
        self::assertSame(1, MerchantLifecycleExport::count());
        Queue::pushed(ExportMerchantLifecycle::class)->first()->handle($this->service());
        self::assertSame(1, MerchantLifecycleExport::first()->attempts);
        $this->travel(1)->days();
        $newId = $this->postJson(self::BASE.'/export', $this->period())->assertStatus(202)->json('data.job_id');
        self::assertNotSame($id, $newId);
        self::assertSame(2, MerchantLifecycleExport::count());
        $this->getJson(self::BASE.'/exports/'.$id.'/download')->assertNotFound();
    }

    private function queueGeneration(): string
    {
        return $this->postJson(self::BASE.'/generate', $this->period())->assertStatus(202)->json('data.generation_id');
    }

    private function service(): MerchantLifecycleReportServiceInterface
    {
        return app(MerchantLifecycleReportServiceInterface::class);
    }

    private function period(): array
    {
        return ['from_month' => '2026-08', 'to_month' => '2026-10'];
    }

    private function asOperator(): void
    {
        $this->actingAs($this->operator, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
    }

    private function data(int $orders): array
    {
        $report = new MerchantLifecycleAccumulator(false, CarbonImmutable::parse('2026-11-19T00:00:00Z'));
        for ($id = 1; $id <= $orders; $id++) {
            $report->merchant('businesses', ['tenant_id' => $id, 'occurred_at' => '2026-08-01T00:00:00Z', 'recorded_at' => '2026-08-01T00:00:00Z',
                'is_test' => false, 'provenance_known' => true, 'baseline_proven' => true, 'coverage' => ['complete' => true]], [], [], true);
        }

        return $report->result();
    }
}
