<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Models\Admin;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Reports\App\Contracts\ProfitSnapshotRefreshInterface;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\DTOs\ProfitSnapshotIdentity;
use Modules\Reports\App\Jobs\ExportReportJob;
use Modules\Reports\App\Jobs\ExportTenantReportJob;
use Modules\Reports\App\Jobs\GenerateProfitSnapshot;
use Modules\Reports\App\Jobs\RefreshLegacyProfitSnapshot;
use Modules\Reports\App\Models\CommerceReportSnapshot;
use Modules\Reports\App\Services\Generators\ProfitReport;
use Modules\Reports\App\Services\ReportService;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ProfitDefinitionRefreshTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function snapshot(?int $tenant = null, string $type = 'profit', string $day = '2026-01-01', array $metadata = []): CommerceReportSnapshot
    {
        return CommerceReportSnapshot::create(['tenant_id' => $tenant, 'report_type' => $type, 'period_granularity' => 'daily', 'period_start' => $day, 'period_end' => $day,
            'generated_at' => now(), 'data' => ['available' => true, 'data' => ['legacy_mixed_manual_amount' => '999.99']] + $metadata]);
    }

    public function test_old_profit_queues_a_refresh_and_both_export_jobs_generate_current_data(): void
    {
        Queue::fake([GenerateProfitSnapshot::class]);
        $tenant = Tenant::factory()->create();
        $this->snapshot(metadata: ['definition_version' => 2]);
        $this->snapshot((int) $tenant->id);
        $service = app(ReportServiceInterface::class);
        Storage::fake('local');
        self::assertSame(['report_type' => 'profit', 'available' => false, 'reason' => 'refresh_queued'], $service->read('profit', null, null, 'daily', '2026-01-01', '2026-01-01'));
        Queue::assertPushed(GenerateProfitSnapshot::class, 1);
        // Execution re-checks current identity and permission, so the direct
        // job runs run under real permitted actors.
        $adminExporter = Admin::factory()->superAdmin()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $tenantExporter = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $jobs = [new ExportReportJob('global-profit', 'profit', null, 'daily', '2026-01-01', '2026-01-01', 'admin-api', (int) $adminExporter->id),
            new ExportTenantReportJob('tenant-profit', 'profit', (int) $tenant->id, null, 'daily', '2026-01-01', '2026-01-01', 'tenant-api', (int) $tenantExporter->id)];
        foreach ($jobs as $index => $job) {
            $job->handle($service);
            $key = $index === 0 ? 'global-profit' : 'tenant-profit';
            self::assertSame('ready', Cache::get(ReportService::cacheKey($key))['status']);
            $document = json_decode(Storage::disk('local')->get('reports/'.$key.'.json'), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame(ProfitReport::DEFINITION_VERSION, $document['definition_version']);
            self::assertSame(['currency_rows' => []], $document['data']);
        }
    }

    public function test_command_only_queues_existing_legacy_windows_in_bounded_pages_and_preserves_other_reports(): void
    {
        Queue::fake([RefreshLegacyProfitSnapshot::class]);
        for ($i = 0; $i < 205; $i++) {
            $this->snapshot(day: now()->startOfYear()->addDays($i)->format('Y-m-d'));
        }
        $this->snapshot(type: 'orders');
        $this->snapshot(day: '2025-01-01', metadata: ['definition_version' => ProfitReport::DEFINITION_VERSION]);
        $this->artisan('reports:refresh-legacy-profit')->expectsOutput('Queued 205 legacy profit snapshot refreshes.')->assertExitCode(0);
        Queue::assertPushed(RefreshLegacyProfitSnapshot::class, 205);
        self::assertSame(207, CommerceReportSnapshot::count());
        self::assertTrue(app(ReportServiceInterface::class)->read('orders', null, null, 'daily', '2026-01-01', '2026-01-01')['available']);
        self::assertSame('999.99', app(ReportServiceInterface::class)->read('orders', null, null, 'daily', '2026-01-01', '2026-01-01')['data']['legacy_mixed_manual_amount']);
    }

    public function test_worker_refreshes_exact_old_window_once_and_rechecks_identity_and_current_workspace(): void
    {
        Queue::fake([RefreshLegacyProfitSnapshot::class]);
        $tenant = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        \DB::table('tenant_vendors')->insert(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $snapshot = $this->snapshot((int) $tenant->id, 'vendor_'.$vendor->id.'_profit');
        CommissionAdjustment::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id,
            'amount' => '7.00', 'created_at' => '2026-01-01 12:00:00']);
        app(ProfitSnapshotRefreshInterface::class)->queueLegacy();
        $job = Queue::pushed(RefreshLegacyProfitSnapshot::class)->first();
        $job->handle(app(ProfitSnapshotRefreshInterface::class));
        $job->handle(app(ProfitSnapshotRefreshInterface::class));
        self::assertSame(1, CommerceReportSnapshot::count());
        self::assertSame(ProfitReport::DEFINITION_VERSION, $snapshot->fresh()->data['definition_version']);
        self::assertArrayNotHasKey('legacy_mixed_manual_amount', $snapshot->fresh()->data['data']);
        self::assertSame('7.00', $snapshot->fresh()->data['data']['currency_rows'][0]['manual_vendor_adjustments']);
        self::assertSame('0.00', $snapshot->fresh()->data['data']['currency_rows'][0]['net_commission']);
        self::assertNull(app(TenantContextInterface::class)->id());
        $other = Tenant::factory()->create();
        $stale = $this->snapshot((int) $other->id, 'vendor_'.$vendor->id.'_profit', '2026-01-02');
        $original = $job->identity;
        $identity = new ProfitSnapshotIdentity((int) $stale->id, $original->tenantId, $original->reportType, $original->granularity, $original->start, $original->end, $original->definitionVersion);
        app(ProfitSnapshotRefreshInterface::class)->refresh($identity);
        self::assertArrayNotHasKey('definition_version', $stale->fresh()->data);
        $blocked = $this->snapshot((int) $tenant->id, 'vendor_'.$vendor->id.'_profit', '2026-01-03');
        app(ProfitSnapshotRefreshInterface::class)->queueLegacy();
        $blockedJob = Queue::pushed(RefreshLegacyProfitSnapshot::class)->first(fn ($queued) => $queued->identity->id === $blocked->id);
        \DB::table('tenant_vendors')->where('tenant_id', $tenant->id)->where('vendor_id', $vendor->id)->update(['status' => 3]);
        $blockedJob->handle(app(ProfitSnapshotRefreshInterface::class));
        self::assertArrayNotHasKey('definition_version', $blocked->fresh()->data);
        $global = $this->snapshot(null, 'vendor_'.$vendor->id.'_profit', '2026-01-04');
        app(ProfitSnapshotRefreshInterface::class)->queueLegacy();
        $globalJob = Queue::pushed(RefreshLegacyProfitSnapshot::class)->first(fn ($queued) => $queued->identity->id === $global->id);
        $globalJob->handle(app(ProfitSnapshotRefreshInterface::class));
        self::assertSame(ProfitReport::DEFINITION_VERSION, $global->fresh()->data['definition_version']);
        self::assertNull($global->fresh()->tenant_id);
        self::assertNull(app(TenantContextInterface::class)->id());
    }

    public function test_already_ready_legacy_profit_artifact_is_withheld_after_actor_check_but_preserved(): void
    {
        Storage::fake('local');
        $service = app(ReportServiceInterface::class);
        $exporter = Admin::factory()->superAdmin()->create();
        foreach (['old-profit' => ['report_type' => 'profit', 'available' => true, 'data' => ['old_mixed' => '99.99']],
            'old-orders' => ['report_type' => 'orders', 'available' => true], 'untyped' => ['old_generic' => 'unclassified']] as $jobId => $payload) {
            Storage::disk('local')->put('reports/'.$jobId.'.json', json_encode($payload));
            Cache::put(ReportService::cacheKey($jobId), ['status' => 'ready', 'actor_type' => 'admin-api', 'actor_id' => (int) $exporter->id, 'download_url' => '/storage/reports/'.$jobId.'.json']);
        }
        $status = $service->exportStatus('old-profit', 'admin-api', (int) $exporter->id);
        self::assertSame('failed', $status['status']);
        self::assertSame('definition_changed', $status['reason']);
        self::assertArrayNotHasKey('download_url', $status);
        self::assertTrue(Storage::disk('local')->exists('reports/old-profit.json'));
        self::assertSame('ready', $service->exportStatus('old-orders', 'admin-api', (int) $exporter->id)['status']);
        self::assertSame('ready', $service->exportStatus('untyped', 'admin-api', (int) $exporter->id)['status']);
        try {
            $service->exportStatus('old-profit', 'admin-api', (int) $exporter->id + 1);
            self::fail('Actor mismatch must remain private.');
        } catch (HttpException $error) {
            self::assertSame(404, $error->getStatusCode());
        }
        $service->generateSnapshot('profit', null, null, 'daily', '2026-01-01', '2026-01-01');
        $job = new ExportReportJob('new-profit', 'profit', null, 'daily', '2026-01-01', '2026-01-01', 'admin-api', (int) $exporter->id);
        app()->call([$job, 'handle']);
        $new = $service->exportStatus('new-profit', 'admin-api', (int) $exporter->id);
        self::assertSame('ready', $new['status']);
        self::assertSame('profit', $new['report_type']);
        self::assertSame(ProfitReport::DEFINITION_VERSION, $new['definition_version']);
        $this->snapshot(type: 'orders');
        $other = new ExportReportJob('new-orders', 'orders', null, 'daily', '2026-01-01', '2026-01-01', 'admin-api', (int) $exporter->id);
        app()->call([$other, 'handle']);
        self::assertSame('ready', $service->exportStatus('new-orders', 'admin-api', (int) $exporter->id)['status']);
        self::assertStringContainsString('999.99', Storage::disk('local')->get('reports/new-orders.json'));
    }

    public function test_legacy_duplicate_cache_rows_refresh_the_original_identity_without_permanent_requeue(): void
    {
        Queue::fake([RefreshLegacyProfitSnapshot::class]);
        $a = $this->snapshot();
        $b = $this->snapshot();
        $service = app(ProfitSnapshotRefreshInterface::class);
        self::assertSame(2, $service->queueLegacy());
        foreach (Queue::pushed(RefreshLegacyProfitSnapshot::class) as $job) {
            $job->handle($service);
        }
        self::assertSame(ProfitReport::DEFINITION_VERSION, $a->fresh()->data['definition_version']);
        self::assertSame(ProfitReport::DEFINITION_VERSION, $b->fresh()->data['definition_version']);
        self::assertSame(0, $service->queueLegacy());
        self::assertSame(2, CommerceReportSnapshot::count());
    }
}
