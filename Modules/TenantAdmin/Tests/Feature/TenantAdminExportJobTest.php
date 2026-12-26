<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobStatus;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobType;
use Modules\TenantAdmin\App\Jobs\ExportTenantAdminsJob;
use Modules\TenantAdmin\App\Jobs\GenerateTenantAdminsImportPreviewJob;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

class TenantAdminExportJobTest extends TestCase
{
    use RefreshDatabase;

    private Admin $platformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $platformRole = Role::create([
            'permission_type' => 'all',
            'permissions' => null,
        ]);

        $this->platformAdmin = $this->createPlatformAdmin($platformRole, 'primary');

        $tenant = Tenant::create([
            'code' => 'EXPORT_JOB_TENANT',
            'email' => 'export-job-tenant@example.test',
            'phone' => '+1000000101',
            'is_active' => 1,
        ]);
        $tenantRole = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => 'all',
            'permissions' => null,
        ]);
        TenantAdmin::create([
            'tenant_id' => $tenant->id,
            'role_id' => $tenantRole->id,
            'name' => 'Exported Tenant Admin',
            'username' => 'exported_tenant_admin',
            'email' => 'exported-tenant-admin@example.test',
            'phone' => '+2000000101',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }

    public function test_export_dispatch_returns_202_with_owned_tracking_job(): void
    {
        Queue::fake();

        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/tenant-admins/export');

        $response->assertAccepted()
            ->assertJsonPath('success', true)
            ->assertJsonPath('statusCode', 202)
            ->assertJsonPath('data.status', 'QUEUED');

        $jobId = $response->json('data.job_id');
        $this->assertIsString($jobId);
        $this->assertNotSame('', $jobId);
        $this->assertDatabaseHas('tenant_admin_export_jobs', [
            'public_id' => $jobId,
            'requester_id' => $this->platformAdmin->id,
            'type' => TenantAdminExportJobType::EXPORT->value,
            'status' => TenantAdminExportJobStatus::QUEUED->value,
        ]);

        Queue::assertPushed(
            ExportTenantAdminsJob::class,
            fn (ExportTenantAdminsJob $job): bool => $job->publicId === $jobId && $job->queue === 'exports'
        );
    }

    public function test_export_status_serializes_every_lifecycle_state_by_enum_name(): void
    {
        $job = $this->createJob();
        $this->actingAs($this->platformAdmin, 'admin-api');

        foreach ([
            TenantAdminExportJobStatus::QUEUED,
            TenantAdminExportJobStatus::PROCESSING,
            TenantAdminExportJobStatus::COMPLETED,
            TenantAdminExportJobStatus::FAILED,
            TenantAdminExportJobStatus::EXPIRED,
        ] as $status) {
            $job->update([
                'status' => $status->value,
                'row_count' => $status === TenantAdminExportJobStatus::COMPLETED ? 1 : null,
                'error_message' => $status === TenantAdminExportJobStatus::FAILED ? 'Export failed.' : null,
                'completed_at' => $status->isTerminal() ? now() : null,
                'expires_at' => $status === TenantAdminExportJobStatus::COMPLETED ? now()->addHour() : null,
            ]);

            $response = $this->getJson("/api/admin/v1/tenant-admins/export/{$job->public_id}/status");

            $response->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.job_id', $job->public_id)
                ->assertJsonPath('data.status', $status->name);
        }
    }

    public function test_completed_export_can_be_downloaded(): void
    {
        $path = 'tenant_admin_exports/completed/tenant_admins.xlsx';
        Storage::disk('local')->put($path, 'xlsx-content');
        $job = $this->createJob([
            'status' => TenantAdminExportJobStatus::COMPLETED->value,
            'storage_disk' => 'local',
            'file_path' => $path,
            'row_count' => 1,
            'completed_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->get("/api/admin/v1/tenant-admins/export/{$job->public_id}/download");

        $response->assertOk()
            ->assertDownload('tenant_admins_export_'.$job->public_id.'.xlsx');
    }

    public function test_another_admin_cannot_read_or_download_the_job(): void
    {
        $job = $this->createJob([
            'status' => TenantAdminExportJobStatus::COMPLETED->value,
            'storage_disk' => 'local',
            'file_path' => 'tenant_admin_exports/private.xlsx',
            'completed_at' => now(),
            'expires_at' => now()->addHour(),
        ]);
        Storage::disk('local')->put($job->file_path, 'private-content');

        $otherAdmin = $this->createPlatformAdmin($this->platformAdmin->role, 'other');

        $statusResponse = $this->actingAs($otherAdmin, 'admin-api')
            ->getJson("/api/admin/v1/tenant-admins/export/{$job->public_id}/status");
        $statusResponse->assertStatus(400)
            ->assertJsonPath('success', false)
            ->assertJsonMissing(['job_id' => $job->public_id]);

        $this->getJson("/api/admin/v1/tenant-admins/export/{$job->public_id}/download")
            ->assertNotFound();
    }

    public function test_expired_completed_job_reports_expired_and_removes_the_artifact(): void
    {
        $path = 'tenant_admin_exports/expired/tenant_admins.xlsx';
        Storage::disk('local')->put($path, 'expired-content');
        $job = $this->createJob([
            'status' => TenantAdminExportJobStatus::COMPLETED->value,
            'storage_disk' => 'local',
            'file_path' => $path,
            'row_count' => 1,
            'completed_at' => now()->subHours(2),
            'expires_at' => now()->subHour(),
        ]);

        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson("/api/admin/v1/tenant-admins/export/{$job->public_id}/status");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.job_id', $job->public_id)
            ->assertJsonPath('data.status', 'EXPIRED');
        $this->assertDatabaseHas('tenant_admin_export_jobs', [
            'public_id' => $job->public_id,
            'status' => TenantAdminExportJobStatus::EXPIRED->value,
            'file_path' => null,
        ]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_import_preview_dispatches_owned_job_and_returns_preview_from_status(): void
    {
        Queue::fake();
        $file = UploadedFile::fake()->create(
            'tenant-admins.xlsx',
            100,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->post('/api/admin/v1/tenant-admins/import/validate', ['file' => $file]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'QUEUED');

        $jobId = $response->json('data.job_id');
        $this->assertIsString($jobId);
        $this->assertNotSame('', $jobId);
        Queue::assertPushed(
            GenerateTenantAdminsImportPreviewJob::class,
            fn (GenerateTenantAdminsImportPreviewJob $job): bool => $job->publicId === $jobId && $job->queue === 'imports'
        );

        $job = TenantAdminExportJob::query()->where('public_id', $jobId)->firstOrFail();
        $job->update([
            'status' => TenantAdminExportJobStatus::COMPLETED->value,
            'stats_snapshot' => ['created' => 1, 'updated' => 0, 'skipped' => 0, 'errors' => []],
            'completed_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        $this->getJson("/api/admin/v1/tenant-admins/import/validate/{$jobId}/status")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.preview.created', 1);
    }

    private function createJob(array $overrides = []): TenantAdminExportJob
    {
        return TenantAdminExportJob::create(array_merge([
            'public_id' => Str::uuid()->toString(),
            'type' => TenantAdminExportJobType::EXPORT->value,
            'status' => TenantAdminExportJobStatus::QUEUED->value,
            'requester_id' => $this->platformAdmin->id,
            'requested_at' => now(),
        ], $overrides));
    }

    private function createPlatformAdmin(Role $role, string $suffix): Admin
    {
        return Admin::create([
            'name' => "Platform Admin {$suffix}",
            'username' => "platform_admin_{$suffix}",
            'email' => "platform-admin-{$suffix}@example.test",
            'phone' => $suffix === 'primary' ? '+2000000201' : '+2000000202',
            'password' => 'Sup3rSecret!1',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }

    public function test_job_status_rejects_receipts_for_the_wrong_operation(): void
    {
        $export = $this->createJob();
        $preview = $this->createJob(['type' => TenantAdminExportJobType::IMPORT_PREVIEW]);
        $this->actingAs($this->platformAdmin, 'admin-api');
        $this->getJson("/api/admin/v1/tenant-admins/export/{$preview->public_id}/status")->assertStatus(400)->assertJsonMissing(['job_id' => $preview->public_id]);
        $this->getJson("/api/admin/v1/tenant-admins/import/validate/{$export->public_id}/status")->assertStatus(400)->assertJsonMissing(['job_id' => $export->public_id]);
    }
}
