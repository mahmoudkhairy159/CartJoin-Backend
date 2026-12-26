<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Coupon\App\Enums\CouponType;
use Modules\Coupon\App\Models\Coupon;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\Enums\CohortWorkStatus;
use Modules\Reports\App\Jobs\ExportTenantReportJob;
use Modules\Reports\App\Jobs\ReconcileReportExports;
use Modules\Reports\App\Models\CommerceReportSnapshot;
use Modules\Reports\App\Models\ReportExportFile;
use Modules\Reports\App\Services\Generators\ProfitReport;
use Modules\Reports\App\Services\ReportService;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Symfony\Component\HttpFoundation\File\File;
use Tests\TestCase;

/**
 * Focused contract acceptance for the actor-bound private download of the
 * legacy generic report exports: the shared reports/exports/{jobId}/download
 * route, durable ownership surviving cache loss, execution-time access
 * re-checks, attempt fencing, exact expiry, path pinning, cleanup cursor
 * and scheduled recovery.
 */
final class GenericReportExportDownloadTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/tenant/v1/reports';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_export_history_cursors_keep_database_order_while_returning_public_ids(): void
    {
        $this->operator(Tenant::factory()->create());
        Queue::fake([ExportTenantReportJob::class]);
        $first = $this->postJson(self::BASE.'/orders/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])
            ->assertOk()->json('data.job_id');
        $row = ReportExportFile::where('public_id', $first)->firstOrFail();
        $ids = [$first];
        for ($i = 1; $i < 27; $i++) {
            $copy = $row->replicate();
            $copy->public_id = (string) Str::uuid();
            $copy->save();
            array_unshift($ids, $copy->public_id);
        }

        $url = self::BASE.'/export-operations?status=queued';
        $page = $this->getJson($url)->assertOk()->assertJsonPath('data.pagination.prev_cursor', null)->json('data');
        self::assertSame(array_slice($ids, 0, 25), array_column($page['data'], 'id'));
        $next = $this->getJson($url.'&cursor='.$page['pagination']['next_cursor'])->assertOk()
            ->assertJsonPath('data.pagination.next_cursor', null)->json('data');
        self::assertSame(array_slice($ids, 25), array_column($next['data'], 'id'));
        $back = $this->getJson($url.'&cursor='.$next['pagination']['prev_cursor'])->assertOk()->json('data');
        self::assertSame($page, $back);
    }

    public function test_a_cancelled_operation_can_be_retried_once_and_replayed_without_duplicate_work(): void
    {
        $this->operator(Tenant::factory()->create());
        Queue::fake([ExportTenantReportJob::class]);
        $id = $this->postJson(self::BASE.'/orders/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])
            ->assertOk()->json('data.job_id');
        $operation = self::BASE.'/export-operations/'.$id;
        $this->postJson($operation.'/retry')->assertConflict();
        $this->postJson($operation.'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->getJson(self::BASE.'/export-operations?status=cancelled')->assertOk()->assertJsonPath('data.data.0.id', $id);
        $retry = $this->postJson($operation.'/retry')->assertOk()->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.retry_of', $id)->json('data.id');
        self::assertNotSame($id, $retry);
        $this->postJson($operation.'/retry')->assertOk()->assertJsonPath('data.id', $retry);
        self::assertSame(1, ReportExportFile::where('retry_of', $id)->count());
        Queue::assertPushed(ExportTenantReportJob::class, 2);
    }

    public function test_download_streams_private_artifact_to_the_owning_actor_only(): void
    {
        [$tenant, $operator] = $this->operator(Tenant::factory()->create());
        $service = app(ReportServiceInterface::class);
        $service->generateSnapshot('orders', (int) $tenant->id, null, 'daily', '2026-11-18', '2026-11-18');
        Queue::fake([ExportTenantReportJob::class]);
        $jobId = $this->postJson(self::BASE.'/orders/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])
            ->assertOk()->json('data.job_id');
        $row = ReportExportFile::where('public_id', $jobId)->firstOrFail();
        self::assertSame(CohortWorkStatus::QUEUED->value, (int) $row->status);
        self::assertSame($operator->id, (int) $row->actor_id);
        self::assertSame($tenant->id, (int) $row->tenant_id);
        Queue::pushed(ExportTenantReportJob::class)->first()->handle($service);

        $status = $this->getJson(self::BASE.'/exports/'.$jobId)->assertOk()->json('data');
        self::assertSame('ready', $status['status']);
        self::assertSame('orders', $status['report_type']);
        self::assertArrayNotHasKey('download_url', $status);
        self::assertArrayNotHasKey('definition_version', $status);
        self::assertArrayHasKey('expires_at', $status);

        $response = $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertOk();
        // The served attachment is the real pinned private file and its actual bytes.
        $file = $response->baseResponse->getFile();
        self::assertInstanceOf(File::class, $file);
        self::assertSame(Storage::disk('local')->path('reports/'.$jobId.'.json'), $file->getPathname());
        self::assertSame('orders', json_decode($file->getContent(), true)['report_type']);
        $headers = $response->baseResponse->headers;
        self::assertTrue($headers->hasCacheControlDirective('private'));
        self::assertTrue($headers->hasCacheControlDirective('no-store'));
        self::assertFalse($headers->hasCacheControlDirective('public'));
        self::assertStringContainsString('filename=orders.json', str_replace('"', '', (string) $headers->get('Content-Disposition')));
        $row->refresh();
        self::assertSame(CohortWorkStatus::READY->value, (int) $row->status);
        self::assertSame('reports/'.$jobId.'.json', $row->path);
        Storage::disk('local')->assertMissing('reports/'.$jobId.'-a1.json.part');

        // The artifact is actor-bound: a permitted colleague in the same store cannot take it.
        $colleagueRole = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $colleague = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $colleagueRole->id]);
        $this->actingAs($colleague, 'tenant-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        $this->getJson(self::BASE.'/exports/'.$jobId)->assertNotFound();
        $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertNotFound();
    }

    public function test_cross_tenant_access_is_404_and_scoped_artifact_stays_bound(): void
    {
        [$tenantA] = $this->operator(Tenant::factory()->create());
        $service = app(ReportServiceInterface::class);
        $service->generateSnapshot('revenue', (int) $tenantA->id, null, 'daily', '2026-11-18', '2026-11-18');
        Queue::fake([ExportTenantReportJob::class]);
        $jobId = $this->postJson(self::BASE.'/revenue/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        Queue::pushed(ExportTenantReportJob::class)->first()->handle($service);
        Storage::disk('local')->put('reports/foreign.json', '{"tenant":"secret"}');

        $this->operator(Tenant::factory()->create());
        $this->getJson(self::BASE.'/exports/'.$jobId)->assertNotFound();
        $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertNotFound();
        $this->get(self::BASE.'/exports/foreign/download')->assertNotFound();
        Storage::disk('local')->assertExists('reports/foreign.json');
    }

    public function test_coupon_export_refreshes_the_report_with_current_campaign_activity(): void
    {
        [$tenant] = $this->operator(Tenant::factory()->create());
        $service = app(ReportServiceInterface::class);
        $date = '2026-11-18';
        $service->generateSnapshot('coupons', (int) $tenant->id, null, 'daily', $date, $date);
        $coupon = Coupon::create(['tenant_id' => $tenant->id, 'code' => 'SAVE10', 'type' => CouponType::FIXED, 'value' => '10.00']);
        DB::table('coupon_redemptions')->insert([
            'tenant_id' => $tenant->id, 'coupon_id' => $coupon->id, 'status' => 'pending', 'created_at' => $date.' 12:00:00',
        ]);

        Queue::fake([ExportTenantReportJob::class]);
        $jobId = $this->postJson(self::BASE.'/coupons/export', ['period' => 'daily', 'from' => $date, 'to' => $date])
            ->assertOk()->json('data.job_id');
        Queue::pushed(ExportTenantReportJob::class)->first()->handle($service);

        $expected = $service->read('coupons', (int) $tenant->id, null, 'daily', $date, $date);
        self::assertSame('SAVE10', $expected['data']['campaigns'][0]['coupon_code']);
        self::assertSame(1, $expected['data']['campaigns'][0]['reserved_uses']);
        $download = $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertOk();
        self::assertSame($expected, json_decode($download->baseResponse->getFile()->getContent(), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_permission_workspace_and_actor_revocation_fail_closed_after_publication(): void
    {
        [$tenant, $operator] = $this->operator(Tenant::factory()->create());
        $service = app(ReportServiceInterface::class);
        $service->generateSnapshot('orders', (int) $tenant->id, null, 'daily', '2026-11-18', '2026-11-18');
        Queue::fake([ExportTenantReportJob::class]);
        $jobId = $this->postJson(self::BASE.'/orders/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        Queue::pushed(ExportTenantReportJob::class)->first()->handle($service);
        $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertOk();

        // Current export permission is re-checked on every status and download.
        // Route authorization answers 403 on the download; the service-level
        // re-check inside the auth-only status endpoint answers 404. Both fail closed.
        $operator->role->update(['permission_type' => 2, 'permissions' => []]);
        $this->getJson(self::BASE.'/exports/'.$jobId)->assertNotFound();
        $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertForbidden();
        $operator->role->update(['permission_type' => 1]);
        $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertOk();

        // A deactivated account is refused by the guard itself (401) — closed either way.
        $operator->update(['is_active' => 0]);
        $this->getJson(self::BASE.'/exports/'.$jobId)->assertUnauthorized();
        $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertUnauthorized();
    }

    public function test_report_filters_reject_non_scalar_input_before_querying_or_queueing(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingAs(Admin::factory()->superAdmin()->create(), 'admin-api');
        $base = '/api/admin/v1/reports/revenue';
        foreach (['tenantId='.$tenant->id.'.9', 'tenant_id=0', 'tenantId[]=1', 'tenantId='.$tenant->id.'&tenant_id=99'] as $query) {
            $this->getJson($base.'?'.$query)->assertUnprocessable()
                ->assertJsonPath('statusCode', 422)->assertJsonValidationErrors('tenantId');
        }
        $this->getJson($base.'?period[]=daily')->assertUnprocessable()->assertJsonValidationErrors('period');
        $this->getJson($base.'?from=2026-02-29')->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->postJson($base.'/export', ['from' => '2026-03-05', 'to' => '2026-03-04'])
            ->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->operator($tenant);
        $this->postJson('/api/tenant/v1/reports/revenue/export', ['from' => ['2026-03-05']])
            ->assertUnprocessable()->assertJsonValidationErrors('from');
        self::assertSame(0, ReportExportFile::query()->count());
    }

    public function test_platform_report_scope_never_widens_on_ambiguous_filters(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingAs(Admin::factory()->superAdmin()->create(), 'admin-api');
        Queue::fake([ExportTenantReportJob::class]);
        $base = '/api/admin/v1/reports/revenue/export';
        $this->postJson($base.'?tenantId='.$tenant->id, ['tenantId' => $tenant->id + 1])
            ->assertUnprocessable()->assertJsonValidationErrors('tenantId');
        foreach (['tenantId', 'tenant_id'] as $field) {
            $jobId = $this->postJson($base, [$field => $tenant->id, 'from' => '2026-11-18'])
                ->assertOk()->json('data.job_id');
            $export = ReportExportFile::query()->where('public_id', $jobId)->firstOrFail();
            self::assertSame($tenant->id, (int) $export->tenant_id);
        }
    }

    public function test_vendor_export_requires_currently_approved_workspace(): void
    {
        $tenant = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        DB::table('tenant_vendors')->insert(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $admin = VendorAdmin::factory()->forVendor($vendor->id)->create();
        $this->actingAs($admin, 'vendor-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        $service = app(ReportServiceInterface::class);
        $service->generateSnapshot('refunds', (int) $tenant->id, $vendor->id, 'daily', '2026-11-18', '2026-11-18');
        Queue::fake([ExportTenantReportJob::class]);
        $base = '/api/vendor/v1/reports';
        $this->getJson($base.'/refunds?to[]=today')->assertUnprocessable()->assertJsonValidationErrors('to');
        $jobId = $this->postJson($base.'/refunds/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        Queue::pushed(ExportTenantReportJob::class)->first()->handle($service);
        $this->getJson($base.'/exports/'.$jobId)->assertOk()->assertJsonPath('data.status', 'ready');
        $this->get($base.'/exports/'.$jobId.'/download')->assertOk();
        self::assertSame($vendor->id, (int) ReportExportFile::where('public_id', $jobId)->value('vendor_id'));

        // Revoking the tenant-vendor approval closes the download even though the file exists.
        DB::table('tenant_vendors')->where(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id])->update(['status' => 3, 'updated_at' => now()]);
        $this->getJson($base.'/exports/'.$jobId)->assertNotFound();
        $this->get($base.'/exports/'.$jobId.'/download')->assertNotFound();
    }

    public function test_vendor_revenue_cannot_read_or_download_a_previous_unscoped_currency_breakdown(): void
    {
        $tenant = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        DB::table('tenant_vendors')->insert(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $admin = VendorAdmin::factory()->forVendor($vendor->id)->create();
        $this->actingAs($admin, 'vendor-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        $service = app(ReportServiceInterface::class);
        $scope = ['revenue', (int) $tenant->id, (int) $vendor->id, 'daily', '2026-11-18', '2026-11-18'];
        $snapshot = $service->generateSnapshot(...$scope);
        $snapshot->update(['data' => ['available' => true, 'report_type' => 'revenue', 'data' => ['by_currency' => [['paid_total' => '999.00']]]]]);
        self::assertFalse($service->read(...$scope)['available']);

        Queue::fake([ExportTenantReportJob::class]);
        $base = '/api/vendor/v1/reports';
        $jobId = $this->postJson($base.'/revenue/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        Queue::pushed(ExportTenantReportJob::class)->first()->handle($service);
        $this->getJson($base.'/exports/'.$jobId)->assertOk()->assertJsonPath('data.status', 'ready');
        $this->get($base.'/exports/'.$jobId.'/download')->assertOk();
        ReportExportFile::where('public_id', $jobId)->update(['definition_version' => null]);
        $this->getJson($base.'/exports/'.$jobId)->assertOk()->assertJsonPath('data.reason', 'definition_changed');
        $this->get($base.'/exports/'.$jobId.'/download')->assertNotFound();
        $history = $base.'/export-operations';
        $this->getJson($history.'?status=ready')->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson($history.'?status=failed')->assertOk()->assertJsonPath('data.data.0.id', $jobId)
            ->assertJsonPath('data.data.0.status', 'failed');
        $this->postJson($history.'/'.$jobId.'/retry')->assertOk()->assertJsonPath('data.retry_of', $jobId)
            ->assertJsonPath('data.status', 'queued');
    }

    public function test_exact_expiry_boundary_and_missing_file_fail_closed(): void
    {
        [$tenant] = $this->operator(Tenant::factory()->create());
        $service = app(ReportServiceInterface::class);
        $service->generateSnapshot('orders', (int) $tenant->id, null, 'daily', '2026-11-18', '2026-11-18');
        Queue::fake([ExportTenantReportJob::class]);
        $jobId = $this->postJson(self::BASE.'/orders/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        Queue::pushed(ExportTenantReportJob::class)->first()->handle($service);
        $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertOk();

        Storage::disk('local')->delete('reports/'.$jobId.'.json');
        $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertNotFound();
        $this->getJson(self::BASE.'/exports/'.$jobId)->assertOk()->assertJsonPath('data.status', 'ready');

        // Exact 24-hour expiry: the instant the artifact becomes due, access closes.
        $this->travel(24)->hours();
        $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertNotFound();
        $this->getJson(self::BASE.'/exports/'.$jobId)->assertNotFound();
    }

    public function test_paths_are_pinned_and_symlink_escapes_are_rejected(): void
    {
        [$tenant] = $this->operator(Tenant::factory()->create());
        $service = app(ReportServiceInterface::class);
        $service->generateSnapshot('orders', (int) $tenant->id, null, 'daily', '2026-11-18', '2026-11-18');
        Queue::fake([ExportTenantReportJob::class]);
        $jobId = $this->postJson(self::BASE.'/orders/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        Queue::pushed(ExportTenantReportJob::class)->first()->handle($service);
        Storage::disk('local')->put('reports/secret.json', 'private-marker');

        // A tampered stored path never widens the pinned derivation.
        ReportExportFile::where('public_id', $jobId)->update(['path' => 'reports/secret.json']);
        $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertNotFound();
        self::assertSame('private-marker', Storage::disk('local')->get('reports/secret.json'));

        // Even a link to another export in this same private directory must fail.
        $disk = Storage::disk('local');
        $path = 'reports/'.$jobId.'.json';
        $pinned = $disk->path($path);
        ReportExportFile::where('public_id', $jobId)->update(['path' => $path]);
        $disk->delete($path);
        $outside = Storage::fake('report-escape-probe');
        $outside->put('outside.json', 'escaped-bytes');
        foreach ([
            $outside->path('outside.json') => 'escaped-bytes',
            $disk->path('reports/secret.json') => 'private-marker',
        ] as $target => $expected) {
            $linked = @symlink($target, $pinned);
            if (! $linked && PHP_OS_FAMILY === 'Windows') {
                // Windows can require elevated privileges to create symlinks.
                continue;
            }
            self::assertTrue($linked, 'Unable to create the symlink fixture');
            try {
                $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertNotFound();
                self::assertSame($expected, file_get_contents($target));
            } finally {
                // Flysystem skips a dangling link if its target has already gone.
                unlink($pinned);
            }
        }
        $outside->delete('outside.json');
        self::assertFalse(is_link($pinned));

        // Restoring the pinned real artifact serves the export again; traversal
        // and unknown identifiers stay 404.
        $contents = '{"report_type":"orders"}';
        $disk->put($path, $contents);
        $download = $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertOk();
        self::assertSame($contents, $download->baseResponse->getFile()->getContent());
        $this->get(self::BASE.'/exports/../../secret/download')->assertNotFound();
        $this->get(self::BASE.'/exports/00000000-0000-4000-8000-000000000000/download')->assertNotFound();
    }

    public function test_status_and_download_survive_cache_eviction_from_the_durable_row(): void
    {
        [$tenant] = $this->operator(Tenant::factory()->create());
        $service = app(ReportServiceInterface::class);
        $service->generateSnapshot('orders', (int) $tenant->id, null, 'daily', '2026-11-18', '2026-11-18');
        Queue::fake([ExportTenantReportJob::class]);
        $jobId = $this->postJson(self::BASE.'/orders/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        Queue::pushed(ExportTenantReportJob::class)->first()->handle($service);
        Cache::flush();

        $this->getJson(self::BASE.'/exports/'.$jobId)->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.report_type', 'orders');
        $response = $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertOk();
        self::assertSame('orders', json_decode($response->baseResponse->getFile()->getContent(), true)['report_type']);
    }

    public function test_legacy_cache_only_exports_download_for_the_matching_admin_only(): void
    {
        $exporter = Admin::factory()->superAdmin()->create();
        $service = app(ReportServiceInterface::class);
        $service->generateSnapshot('revenue', null, null, 'daily', '2026-11-18', '2026-11-18');
        $jobId = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        Cache::put(ReportService::cacheKey($jobId), ['status' => 'ready', 'actor_type' => 'admin-api', 'actor_id' => $exporter->id, 'download_url' => '/storage/reports/'.$jobId.'.json', 'expires_at' => now()->addHour()->toIso8601String(), 'report_type' => 'revenue']);
        Storage::disk('local')->put('reports/'.$jobId.'.json', json_encode($service->read('revenue', null, null, 'daily', '2026-11-18', '2026-11-18')));

        $this->actingAs($exporter, 'admin-api');
        $response = $this->get('/api/admin/v1/reports/exports/'.$jobId.'/download')->assertOk();
        self::assertSame('revenue', json_decode($response->baseResponse->getFile()->getContent(), true)['report_type']);
        $this->actingAs(Admin::factory()->superAdmin()->create(), 'admin-api');
        $this->get('/api/admin/v1/reports/exports/'.$jobId.'/download')->assertNotFound();

        // Scoped legacy cache entries carry no verifiable workspace scope: closed, never guessed.
        [$tenant, $operator] = $this->operator(Tenant::factory()->create());
        $legacyTenantId = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        Cache::put(ReportService::cacheKey($legacyTenantId), ['status' => 'ready', 'actor_type' => 'tenant-api', 'actor_id' => $operator->id, 'expires_at' => now()->addHour()->toIso8601String(), 'report_type' => 'orders']);
        Storage::disk('local')->put('reports/'.$legacyTenantId.'.json', '{}');
        $this->get(self::BASE.'/exports/'.$legacyTenantId.'/download')->assertNotFound();
    }

    public function test_admin_download_stays_bound_to_the_stored_explicit_scope(): void
    {
        $admin = Admin::factory()->superAdmin()->create();
        $tenant = Tenant::factory()->create();
        $this->actingAs($admin, 'admin-api');
        $service = app(ReportServiceInterface::class);
        $service->generateSnapshot('revenue', (int) $tenant->id, null, 'daily', '2026-11-18', '2026-11-18');
        Queue::fake([ExportTenantReportJob::class]);
        $jobId = $this->postJson('/api/admin/v1/reports/revenue/export?tenantId='.$tenant->id, ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        self::assertSame($tenant->id, (int) ReportExportFile::where('public_id', $jobId)->value('tenant_id'));
        Queue::pushed(ExportTenantReportJob::class)->first()->handle($service);
        $this->getJson('/api/admin/v1/reports/exports/'.$jobId)->assertOk()->assertJsonPath('data.status', 'ready');
        $this->get('/api/admin/v1/reports/exports/'.$jobId.'/download')->assertOk();

        // A deleted stored-scope tenant closes access: the stored explicit
        // filter is never silently widened to platform-global.
        $tenant->delete();
        $this->getJson('/api/admin/v1/reports/exports/'.$jobId)->assertNotFound();
        $this->get('/api/admin/v1/reports/exports/'.$jobId.'/download')->assertNotFound();
    }

    public function test_profit_definition_gate_holds_for_durable_exports_and_withholds_old_artifacts(): void
    {
        [$tenant] = $this->operator(Tenant::factory()->create());
        CommerceReportSnapshot::create(['tenant_id' => $tenant->id, 'report_type' => 'profit', 'period_granularity' => 'daily', 'period_start' => '2026-11-18', 'period_end' => '2026-11-18',
            'generated_at' => now(), 'data' => ['report_type' => 'profit', 'available' => true, 'data' => ['legacy_mixed' => '9.99'], 'definition_version' => 1]]);
        $service = app(ReportServiceInterface::class);
        Queue::fake([ExportTenantReportJob::class]);
        $staleId = $this->postJson(self::BASE.'/profit/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        $job = Queue::pushed(ExportTenantReportJob::class)->first();
        $job->handle($service);
        $stale = ReportExportFile::where('public_id', $staleId)->firstOrFail();
        self::assertSame(CohortWorkStatus::READY->value, (int) $stale->status);
        self::assertSame(ProfitReport::DEFINITION_VERSION, (int) $stale->definition_version);
        $this->assertStringNotContainsString('legacy_mixed', Storage::disk('local')->get('reports/'.$staleId.'.json'));
        $stale->update(['definition_version' => 2]);
        Storage::disk('local')->assertMissing('reports/'.$staleId.'-a1.json.part');
        $this->getJson(self::BASE.'/exports/'.$staleId)->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.reason', 'definition_changed');
        $this->get(self::BASE.'/exports/'.$staleId.'/download')->assertNotFound();

        $service->generateSnapshot('profit', (int) $tenant->id, null, 'daily', '2026-11-19', '2026-11-19');
        $freshId = $this->postJson(self::BASE.'/profit/export', ['period' => 'daily', 'from' => '2026-11-19', 'to' => '2026-11-19'])->assertOk()->json('data.job_id');
        Queue::pushed(ExportTenantReportJob::class)->last()->handle($service);
        $this->getJson(self::BASE.'/exports/'.$freshId)->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.definition_version', ProfitReport::DEFINITION_VERSION);
        $this->get(self::BASE.'/exports/'.$freshId.'/download')->assertOk();
    }

    public function test_access_revoked_before_execution_fails_the_export_closed(): void
    {
        [$tenant, $operator] = $this->operator(Tenant::factory()->create());
        $service = app(ReportServiceInterface::class);
        $service->generateSnapshot('orders', (int) $tenant->id, null, 'daily', '2026-11-18', '2026-11-18');
        Queue::fake([ExportTenantReportJob::class]);
        $jobId = $this->postJson(self::BASE.'/orders/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        $operator->update(['is_active' => 0]);
        Queue::pushed(ExportTenantReportJob::class)->first()->handle($service);

        $row = ReportExportFile::where('public_id', $jobId)->firstOrFail();
        self::assertSame(CohortWorkStatus::FAILED->value, (int) $row->status);
        self::assertSame('access_revoked', $row->failure_reason);
        Storage::disk('local')->assertMissing('reports/'.$jobId.'.json');
        $this->getJson(self::BASE.'/exports/'.$jobId)->assertUnauthorized();
        $this->get(self::BASE.'/exports/'.$jobId.'/download')->assertUnauthorized();

        // A replayed execution cannot resurrect the failed durable run.
        Queue::pushed(ExportTenantReportJob::class)->first()->handle($service);
        self::assertSame(CohortWorkStatus::FAILED->value, (int) $row->fresh()->status);
    }

    public function test_attempt_fencing_blocks_late_stale_and_expired_publication(): void
    {
        [$tenant] = $this->operator(Tenant::factory()->create());
        $service = app(ReportServiceInterface::class);
        $service->generateSnapshot('orders', (int) $tenant->id, null, 'daily', '2026-11-18', '2026-11-18');
        Queue::fake([ExportTenantReportJob::class]);
        $jobId = $this->postJson(self::BASE.'/orders/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        $row = ReportExportFile::where('public_id', $jobId)->firstOrFail();
        $pinned = 'reports/'.$jobId.'.json';

        // (a) A completion arriving after the exact expiry cannot publish or leave a file.
        self::assertTrue($service->claimExportRun($row));
        $claimed = $row->refresh();
        self::assertSame(1, (int) $claimed->attempts);
        Storage::disk('local')->put('reports/'.$jobId.'-a1.json.part', '{"late":true}');
        $this->travel(24)->hours();
        $service->completeExportRun($claimed, 1, 'reports/'.$jobId.'-a1.json.part', null);
        self::assertSame(CohortWorkStatus::PROCESSING->value, (int) $claimed->refresh()->status);
        Storage::disk('local')->assertMissing($pinned);
        Storage::disk('local')->assertMissing('reports/'.$jobId.'-a1.json.part');

        // (b) A superseded attempt cannot displace a newer published result.
        ReportExportFile::where('public_id', $jobId)->update(['status' => CohortWorkStatus::READY->value, 'attempts' => 2, 'path' => $pinned, 'expires_at' => now()->addHour()]);
        Storage::disk('local')->put($pinned, '{"result":"newer"}');
        Storage::disk('local')->put('reports/'.$jobId.'-a1.json.part', '{"result":"older"}');
        $service->completeExportRun($claimed, 1, 'reports/'.$jobId.'-a1.json.part', null);
        self::assertSame(2, (int) $claimed->refresh()->attempts);
        self::assertSame('{"result":"newer"}', Storage::disk('local')->get($pinned));
        Storage::disk('local')->assertMissing('reports/'.$jobId.'-a1.json.part');

        // (c) A stale failure cannot demote a published result either.
        $service->failExportRun($jobId, new \RuntimeException('late failure'), 1);
        self::assertSame(CohortWorkStatus::READY->value, (int) $claimed->refresh()->status);

        // (d) An expired queued claim cannot start a run at all.
        ReportExportFile::where('public_id', $jobId)->update(['status' => CohortWorkStatus::QUEUED->value, 'attempts' => 0, 'expires_at' => now()->subMinute()]);
        self::assertFalse($service->claimExportRun($claimed));
        self::assertSame(CohortWorkStatus::QUEUED->value, (int) $claimed->refresh()->status);

        // (e) A stale pre-recovery row snapshot cannot reuse or reset an attempt number.
        $staleJobId = $this->postJson(self::BASE.'/orders/export', ['period' => 'daily', 'from' => '2026-11-19', 'to' => '2026-11-19'])->assertOk()->json('data.job_id');
        $staleRow = ReportExportFile::where('public_id', $staleJobId)->firstOrFail();
        ReportExportFile::where('public_id', $staleJobId)->update(['attempts' => 2]);
        self::assertFalse($service->claimExportRun($staleRow));
        self::assertSame(2, (int) $staleRow->refresh()->attempts);
        self::assertSame(CohortWorkStatus::QUEUED->value, (int) $staleRow->refresh()->status);

        // The frozen request tuple is never rewritten by lifecycle updates.
        $final = $claimed->refresh();
        self::assertSame('orders', $final->report_type);
        self::assertSame($tenant->id, (int) $final->tenant_id);
        self::assertSame('2026-11-18', $final->period_start->format('Y-m-d'));
    }

    public function test_cleanup_cursor_advances_past_starved_rows_and_retries_failed_deletions(): void
    {
        [$tenant] = $this->operator(Tenant::factory()->create());
        $service = app(ReportServiceInterface::class);
        $now = now()->toDateTimeString();
        $expired = now()->subMinutes(5)->toDateTimeString();
        $payload = [];
        foreach (range(1, 105) as $i) {
            $publicId = sprintf('%08x-0000-4000-8000-000000000000', $i);
            $payload[] = ['public_id' => $publicId, 'report_type' => 'orders', 'tenant_id' => $tenant->id, 'vendor_id' => null,
                'period_granularity' => 1, 'period_start' => '2026-11-18', 'period_end' => '2026-11-18',
                'status' => CohortWorkStatus::READY->value, 'attempts' => 1, 'available_at' => $now, 'expires_at' => $expired,
                'actor_type' => 2, 'actor_id' => 1, 'definition_version' => null, 'path' => 'reports/'.$publicId.'.json',
                'failure_reason' => null, 'error_class' => null, 'cleaned_at' => null, 'created_at' => $now, 'updated_at' => $now];
        }
        ReportExportFile::query()->insert($payload);
        // Real artifacts for the first two rows and an undeletable directory for the third.
        foreach ([1, 2] as $i) {
            Storage::disk('local')->put(sprintf('reports/%08x-0000-4000-8000-000000000000.json', $i), '{"expired":true}');
        }
        $blockedId = sprintf('%08x-0000-4000-8000-000000000000', 3);
        mkdir(Storage::disk('local')->path('reports/'.$blockedId.'.json'));
        Storage::disk('local')->put('cohort-reports/unrelated.json', 'preserve');

        (new ReconcileReportExports)->handle($service);
        self::assertSame(99, ReportExportFile::query()->whereNotNull('cleaned_at')->count(), 'A failed deletion must not consume the bounded pass.');
        Storage::disk('local')->assertMissing(sprintf('reports/%08x-0000-4000-8000-000000000000.json', 1));
        Storage::disk('local')->assertMissing(sprintf('reports/%08x-0000-4000-8000-000000000000.json', 2));
        Storage::disk('local')->assertExists('cohort-reports/unrelated.json');

        (new ReconcileReportExports)->handle($service);
        self::assertSame(104, ReportExportFile::query()->whereNotNull('cleaned_at')->count());

        // Clearing the blocker lets the retry complete the cursor.
        rmdir(Storage::disk('local')->path('reports/'.$blockedId.'.json'));
        (new ReconcileReportExports)->handle($service);
        self::assertSame(105, ReportExportFile::query()->whereNotNull('cleaned_at')->count());
        self::assertSame(105, ReportExportFile::query()->whereNull('path')->count());
        Storage::disk('local')->assertExists('cohort-reports/unrelated.json');
    }

    public function test_repair_deletes_expired_files_and_redispatches_lost_queued_work(): void
    {
        [$tenant] = $this->operator(Tenant::factory()->create());
        $service = app(ReportServiceInterface::class);
        $service->generateSnapshot('orders', (int) $tenant->id, null, 'daily', '2026-11-18', '2026-11-18');
        $service->generateSnapshot('payments', (int) $tenant->id, null, 'daily', '2026-11-18', '2026-11-18');
        Queue::fake([ExportTenantReportJob::class]);

        $expiredId = $this->postJson(self::BASE.'/orders/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        Queue::pushed(ExportTenantReportJob::class)->first()->handle($service);
        $lostId = $this->postJson(self::BASE.'/revenue/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        $stalledId = $this->postJson(self::BASE.'/payments/export', ['period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18'])->assertOk()->json('data.job_id');
        ReportExportFile::where('public_id', $expiredId)->update(['expires_at' => now()->subMinutes(5)]);
        ReportExportFile::where('public_id', $lostId)->update(['updated_at' => now()->subMinutes(31)]);
        ReportExportFile::where('public_id', $stalledId)->update(['status' => CohortWorkStatus::PROCESSING->value, 'updated_at' => now()->subMinutes(31)]);

        (new ReconcileReportExports)->handle($service);

        Storage::disk('local')->assertMissing('reports/'.$expiredId.'.json');
        self::assertNull(ReportExportFile::where('public_id', $expiredId)->value('path'));
        self::assertNotNull(ReportExportFile::where('public_id', $expiredId)->value('cleaned_at'));
        self::assertSame(CohortWorkStatus::FAILED->value, (int) ReportExportFile::where('public_id', $stalledId)->value('status'));
        self::assertSame(CohortWorkStatus::QUEUED->value, (int) ReportExportFile::where('public_id', $lostId)->value('status'));

        // Broker loss is repaired: the durable queued run is re-dispatched and publishes.
        Queue::assertPushed(ExportTenantReportJob::class, 4);
        Queue::pushed(ExportTenantReportJob::class)->last()->handle($service);
        $this->get(self::BASE.'/exports/'.$lostId.'/download')->assertOk();
    }

    /** @return array{0: Tenant, 1: TenantAdmin} */
    private function operator(Tenant $tenant): array
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $operator = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $this->actingAs($operator, 'tenant-api')->withHeader('X-Tenant-ID', (string) $tenant->id);

        return [$tenant, $operator];
    }
}
