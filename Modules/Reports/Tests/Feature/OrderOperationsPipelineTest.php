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
use Modules\Reports\App\Contracts\OrderOperationsAggregateInterface;
use Modules\Reports\App\Contracts\OrderOperationsReportServiceInterface;
use Modules\Reports\App\Jobs\ExportOrderOperations;
use Modules\Reports\App\Jobs\GenerateOrderOperations;
use Modules\Reports\App\Models\OrderOperationsExport;
use Modules\Reports\App\Models\OrderOperationsGeneration;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class OrderOperationsPipelineTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/tenant/v1/reports/order-operations';

    private Tenant $tenant;

    private TenantAdmin $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:00:00Z'));
        $this->tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $this->operator = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        Queue::fake([GenerateOrderOperations::class, ExportOrderOperations::class]);
        Storage::fake('local');
    }

    public function test_read_requires_authentication_permission_and_never_runs_aggregate(): void
    {
        $this->mock(OrderOperationsAggregateInterface::class)->shouldNotReceive('generateAt');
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
        foreach ([['from' => '2026-11-19', 'to' => '2026-11-19'], ['from' => '2026-08-01', 'to' => '2026-11-18'],
            ['from' => '2026-11-20', 'to' => '2026-11-10'], ['from' => '2026-02-30', 'to' => '2026-03-01'],
            ['tenant_id' => 99], ['tenantId' => 99]] as $invalid) {
            $this->postJson(self::BASE.'/generate', $invalid)->assertUnprocessable()->assertJsonStructure(['errors', 'statusCode', 'message']);
        }
        $this->postJson(self::BASE.'/generate', [])->assertStatus(202);
        $row = OrderOperationsGeneration::firstOrFail();
        self::assertSame('2026-10-20', $row->period_start);
        self::assertSame('2026-11-18', $row->period_end);
        self::assertSame('2026-11-19T00:00:00+00:00', $row->as_of->toIso8601String());
    }

    public function test_generation_is_durable_idempotent_queued_and_frozen_before_lightweight_read(): void
    {
        $this->asOperator();
        $this->mock(OrderOperationsAggregateInterface::class)->shouldReceive('generateAt')->once()
            ->with($this->tenant->id, null, '2026-11-10', '2026-11-17', '2026-11-19 00:00:00')->andReturn($this->data(1));
        $id = $this->queueGeneration();
        self::assertSame($id, $this->queueGeneration());
        self::assertSame(1, OrderOperationsGeneration::count());
        $this->getJson(self::BASE.'?from=2026-11-10&to=2026-11-17')->assertJsonPath('data.available', false);
        $job = Queue::pushed(GenerateOrderOperations::class)->first();
        self::assertIsInt($job->generationId);
        $job->handle($this->service());
        $job->handle($this->service());
        $this->getJson(self::BASE.'/generations/'.$id)->assertJsonPath('data.status', 'ready');
        $this->getJson(self::BASE.'?from=2026-11-10&to=2026-11-17')->assertOk()
            ->assertJsonPath('data.data.population.orders', 1)->assertJsonPath('data.stale', false);
        self::assertSame(1, OrderOperationsGeneration::first()->attempts);
    }

    public function test_broker_failure_keeps_work_repairable_without_resetting_observation(): void
    {
        $this->asOperator();
        $original = app(Dispatcher::class);
        $this->mock(Dispatcher::class)->shouldReceive('dispatch')->andThrow(new \RuntimeException('controlled broker loss'));
        $id = $this->queueGeneration();
        self::assertSame(0, OrderOperationsGeneration::first()->attempts);
        $this->app->instance(Dispatcher::class, $original);
        $this->mock(OrderOperationsAggregateInterface::class)->shouldReceive('generateAt')->once()->andReturn($this->data(1));
        $this->service()->repair();
        $job = Queue::pushed(GenerateOrderOperations::class)->first();
        $job->handle($this->service());
        $this->getJson(self::BASE.'/generations/'.$id)->assertJsonPath('data.status', 'ready');
    }

    public function test_failures_exhaust_three_attempts_without_operator_budget_reset(): void
    {
        $this->asOperator();
        $this->mock(OrderOperationsAggregateInterface::class)->shouldReceive('generateAt')->times(3)->andThrow(new \RuntimeException('controlled source failure'));
        $id = $this->queueGeneration();
        $row = OrderOperationsGeneration::firstOrFail();
        for ($i = 0; $i < 4; $i++) {
            $this->service()->process((int) $row->id);
            $this->travel(5)->minutes();
        }
        self::assertSame(3, $row->fresh()->attempts);
        $this->getJson(self::BASE.'/generations/'.$id)->assertJsonPath('data.status', 'failed');
        $this->postJson(self::BASE.'/generate', $this->period())->assertStatus(202)->assertJsonPath('data.status', 'failed');
        self::assertSame(1, OrderOperationsGeneration::count());
    }

    public function test_reclaimed_lease_cannot_publish_stale_worker_data(): void
    {
        $this->asOperator();
        $this->queueGeneration();
        $row = OrderOperationsGeneration::firstOrFail();
        $calls = 0;
        $this->mock(OrderOperationsAggregateInterface::class)->shouldReceive('generateAt')->twice()->andReturnUsing(function () use (&$calls, $row): array {
            if (++$calls === 1) {
                DB::table('order_operations_generations')->where('id', $row->id)->update(['status' => 1]);
                $this->service()->process((int) $row->id);

                return $this->data(1);
            }

            return $this->data(2);
        });
        $this->service()->process((int) $row->id);
        self::assertSame(2, $row->fresh()->attempts);
        $this->getJson(self::BASE.'?from=2026-11-10&to=2026-11-17')->assertJsonPath('data.data.population.orders', 2);
    }

    public function test_late_older_cutoff_cannot_replace_a_newer_published_snapshot(): void
    {
        $this->asOperator();
        $this->queueGeneration();
        $old = OrderOperationsGeneration::firstOrFail();
        $this->travel(1)->days();
        $this->queueGeneration();
        $new = OrderOperationsGeneration::latest('id')->firstOrFail();
        $this->mock(OrderOperationsAggregateInterface::class)->shouldReceive('generateAt')->twice()->andReturn($this->data(2), $this->data(1));
        $this->service()->process((int) $new->id);
        $this->service()->process((int) $old->id);
        $this->getJson(self::BASE.'?from=2026-11-10&to=2026-11-17')->assertJsonPath('data.as_of', '2026-11-20T00:00:00+00:00')
            ->assertJsonPath('data.data.population.orders', 2);
    }

    public function test_exports_are_queued_private_scoped_and_expire_after_twenty_four_hours(): void
    {
        $this->asOperator();
        $this->mock(OrderOperationsAggregateInterface::class)->shouldReceive('generateAt')->once()->andReturn($this->data(1));
        $this->queueGeneration();
        Queue::pushed(GenerateOrderOperations::class)->first()->handle($this->service());
        $id = $this->postJson(self::BASE.'/export', $this->period())->assertStatus(202)->json('data.job_id');
        $this->getJson(self::BASE.'/exports/'.$id)->assertJsonPath('data.status', 'queued');
        Queue::pushed(ExportOrderOperations::class)->first()->handle($this->service());
        $this->getJson(self::BASE.'/exports/'.$id)->assertJsonPath('data.status', 'ready');
        Storage::disk('local')->put('order-operations/'.$id.'-2.json', 'controlled unacknowledged attempt');
        Storage::disk('local')->put('order-operations/'.$id.'-3.json', 'controlled abandoned attempt');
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
        self::assertSame([], Storage::disk('local')->allFiles('order-operations'));
        self::assertTrue(Storage::disk('local')->exists('another-feature/keep.json'));
    }

    public function test_foreign_store_cannot_inspect_generation_and_blocked_issuer_cannot_publish(): void
    {
        $this->asOperator();
        $this->mock(OrderOperationsAggregateInterface::class)->shouldNotReceive('generateAt');
        $id = $this->queueGeneration();
        $this->operator->update(['blocked' => 1]);
        Queue::pushed(GenerateOrderOperations::class)->first()->handle($this->service());
        self::assertSame(1, OrderOperationsGeneration::first()->status);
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
        $this->mock(OrderOperationsAggregateInterface::class)->shouldReceive('generateAt')->once()->andReturn($this->data(1));
        $this->queueGeneration();
        Queue::pushed(GenerateOrderOperations::class)->first()->handle($this->service());
        $id = $this->postJson(self::BASE.'/export', $this->period())->assertStatus(202)->json('data.job_id');
        Queue::pushed(ExportOrderOperations::class)->first()->handle($this->service());
        $this->tenant->delete();
        self::assertSame(1, OrderOperationsExport::where('public_id', $id)->count());
        try {
            $this->service()->download((int) $this->tenant->id, null, 'tenant-api', (int) $this->operator->id, $id);
            self::fail('Removed owner must not download retained export data.');
        } catch (HttpException $e) {
            self::assertSame(404, $e->getStatusCode());
        }
        $this->travel(1)->days();
        $this->service()->repair();
        self::assertSame([], Storage::disk('local')->allFiles('order-operations'));
        self::assertNotNull(OrderOperationsExport::first()->files_cleaned_at);
    }

    public function test_private_file_cleanup_failure_does_not_block_unrelated_generation_repair(): void
    {
        $this->asOperator();
        $this->mock(OrderOperationsAggregateInterface::class)->shouldReceive('generateAt')->once()->andReturn($this->data(1));
        $this->queueGeneration();
        Queue::pushed(GenerateOrderOperations::class)->first()->handle($this->service());
        $this->postJson(self::BASE.'/export', $this->period())->assertStatus(202);
        $this->travel(1)->days();
        $this->queueGeneration();
        $before = Queue::pushed(GenerateOrderOperations::class)->count();
        $filesystem = Storage::getFacadeRoot();
        Storage::shouldReceive('disk')->with('local')->andThrow(new \RuntimeException('controlled filesystem outage'));
        try {
            $this->service()->repair();
        } finally {
            Storage::swap($filesystem);
        }
        self::assertSame($before + 1, Queue::pushed(GenerateOrderOperations::class)->count());
    }

    public function test_admin_global_and_store_query_scopes_remain_distinct(): void
    {
        app(TenantContextInterface::class)->end();
        $actor = Admin::factory()->superAdmin()->create();
        $this->actingAs($actor, 'admin-api');
        $base = '/api/admin/v1/reports/order-operations';
        $this->mock(OrderOperationsAggregateInterface::class)->shouldReceive('generateAt')->once()
            ->with($this->tenant->id, null, '2026-11-10', '2026-11-17', '2026-11-19 00:00:00')->andReturn($this->data(1));
        $this->postJson($base.'/generate?tenantId='.$this->tenant->id, $this->period())->assertStatus(202);
        Queue::pushed(GenerateOrderOperations::class)->first()->handle($this->service());
        $query = '?from=2026-11-10&to=2026-11-17';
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
        $base = '/api/vendor/v1/reports/order-operations';
        $this->mock(OrderOperationsAggregateInterface::class)->shouldReceive('generateAt')->once()
            ->with($this->tenant->id, $vendor->id, '2026-11-10', '2026-11-17', '2026-11-19 00:00:00')->andReturn($this->data(1));
        $this->postJson($base.'/generate', $this->period())->assertStatus(202);
        Queue::pushed(GenerateOrderOperations::class)->first()->handle($this->service());
        $id = $this->postJson($base.'/export', $this->period())->assertStatus(202)->json('data.job_id');
        Queue::pushed(ExportOrderOperations::class)->first()->handle($this->service());
        $this->getJson($base.'/exports/'.$id.'/download')->assertOk();
        DB::table('tenant_vendors')->where(['tenant_id' => $this->tenant->id, 'vendor_id' => $vendor->id])->update(['status' => 3]);
        $this->getJson($base.'/exports/'.$id)->assertNotFound();
        $this->getJson($base.'/exports/'.$id.'/download')->assertNotFound();
        $this->getJson($base.'?from=2026-11-10&to=2026-11-17')->assertNotFound();
    }

    public function test_duplicate_export_requests_share_one_budget_and_next_day_never_revives_the_old_private_link(): void
    {
        $this->asOperator();
        $this->mock(OrderOperationsAggregateInterface::class)->shouldReceive('generateAt')->once()->andReturn($this->data(1));
        $this->queueGeneration();
        Queue::pushed(GenerateOrderOperations::class)->first()->handle($this->service());
        $id = $this->postJson(self::BASE.'/export', $this->period())->assertStatus(202)->json('data.job_id');
        self::assertSame($id, $this->postJson(self::BASE.'/export', $this->period())->assertStatus(202)->json('data.job_id'));
        self::assertSame(1, OrderOperationsExport::count());
        Queue::pushed(ExportOrderOperations::class)->first()->handle($this->service());
        self::assertSame(1, OrderOperationsExport::first()->attempts);
        $this->travel(1)->days();
        $newId = $this->postJson(self::BASE.'/export', $this->period())->assertStatus(202)->json('data.job_id');
        self::assertNotSame($id, $newId);
        self::assertSame(2, OrderOperationsExport::count());
        $this->getJson(self::BASE.'/exports/'.$id.'/download')->assertNotFound();
    }

    private function queueGeneration(): string
    {
        return $this->postJson(self::BASE.'/generate', $this->period())->assertStatus(202)->json('data.generation_id');
    }

    private function service(): OrderOperationsReportServiceInterface
    {
        return app(OrderOperationsReportServiceInterface::class);
    }

    private function period(): array
    {
        return ['from' => '2026-11-10', 'to' => '2026-11-17'];
    }

    private function asOperator(): void
    {
        $this->actingAs($this->operator, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
    }

    private function data(int $orders): array
    {
        return ['population' => ['basis' => 'placed_child_orders', 'orders' => $orders, 'first_party_orders' => $orders, 'vendor_orders' => 0],
            'cancellation' => ['measurement' => 'observed_as_of', 'observed_share_pct' => '0.00'], 'cancellation_event_counts' => ['count' => 0],
            'lifecycle_as_of' => ['open' => $orders, 'terminal' => 0, 'unknown' => 0], 'dispatch' => [], 'sla' => ['available' => false], 'coverage' => ['complete' => true]];
    }
}
