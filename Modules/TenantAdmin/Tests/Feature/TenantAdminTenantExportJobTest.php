<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobStatus;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobType;
use Modules\TenantAdmin\App\Exports\TenantAdminsExport;
use Modules\TenantAdmin\App\Jobs\ExportTenantAdminsJob;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;
use Modules\TenantAdmin\App\Models\TenantRole;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Tenant-guard sibling of TenantAdminExportJobTest: the tenant surface can
 * queue an export, poll it, and download it, mirroring users/export on the
 * same guard. Ownership is the (guard, id) pair plus the tenant scope, so a
 * job is never visible across guards or tenants (Constitution Principle I).
 */
class TenantAdminTenantExportJobTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private TenantAdmin $adminA;

    private TenantAdmin $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->tenantA = Tenant::create([
            'code' => 'EXPORT_TENANT_A',
            'email' => 'export-a@example.test',
            'phone' => '+1000000301',
            'is_active' => 1,
        ]);
        $this->tenantB = Tenant::create([
            'code' => 'EXPORT_TENANT_B',
            'email' => 'export-b@example.test',
            'phone' => '+1000000302',
            'is_active' => 1,
        ]);

        $this->adminA = $this->createTenantAdmin($this->tenantA, 'a', 'all');
        $this->adminB = $this->createTenantAdmin($this->tenantB, 'b', 'all');

        // Tenant resolution is opt-in per test file (see TenantAdminControllerTest).
        config(['tenancy.enabled' => true]);
    }

    public function test_unauthenticated_requests_receive_401(): void
    {
        $job = $this->createJob($this->adminA);

        $this->postJson('/api/tenant/v1/tenant-admins/export')->assertUnauthorized();
        $this->getJson("/api/tenant/v1/tenant-admins/export/{$job->public_id}/status")->assertUnauthorized();
        $this->getJson("/api/tenant/v1/tenant-admins/export/{$job->public_id}/download")->assertUnauthorized();
    }

    public function test_admin_without_export_permission_receives_403(): void
    {
        $denied = $this->createTenantAdmin($this->tenantA, 'denied', 'custom', ['tenant-admins.show']);
        $job = $this->createJob($denied);

        $this->actingAs($denied, 'tenant-api')
            ->getJson("/api/tenant/v1/tenant-admins/export/{$job->public_id}/status")
            ->assertForbidden()
            ->assertJsonPath('statusCode', 403);

        $this->actingAs($denied, 'tenant-api')
            ->getJson("/api/tenant/v1/tenant-admins/export/{$job->public_id}/download")
            ->assertForbidden();
    }

    public function test_export_dispatch_returns_202_with_tenant_scoped_owned_job(): void
    {
        Queue::fake();

        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->postJson('/api/tenant/v1/tenant-admins/export');

        $response->assertAccepted()
            ->assertJsonPath('success', true)
            ->assertJsonPath('statusCode', 202)
            ->assertJsonPath('data.status', 'QUEUED');

        $jobId = $response->json('data.job_id');
        $this->assertIsString($jobId);

        $this->assertDatabaseHas('tenant_admin_export_jobs', [
            'public_id' => $jobId,
            'requester_guard' => 'tenant-api',
            'requester_id' => $this->adminA->id,
            'tenant_id' => $this->tenantA->id,
        ]);
        Queue::assertPushed(ExportTenantAdminsJob::class);
    }

    public function test_status_reports_lifecycle_state_by_enum_name(): void
    {
        $job = $this->createJob($this->adminA);
        $this->actingAs($this->adminA, 'tenant-api');

        foreach ([
            TenantAdminExportJobStatus::QUEUED,
            TenantAdminExportJobStatus::PROCESSING,
            TenantAdminExportJobStatus::COMPLETED,
            TenantAdminExportJobStatus::FAILED,
        ] as $status) {
            $job->update([
                'status' => $status->value,
                'row_count' => $status === TenantAdminExportJobStatus::COMPLETED ? 1 : null,
                'error_message' => $status === TenantAdminExportJobStatus::FAILED ? 'Export failed.' : null,
                'completed_at' => $status->isTerminal() ? now() : null,
                'expires_at' => $status === TenantAdminExportJobStatus::COMPLETED ? now()->addHour() : null,
            ]);

            $response = $this->getJson("/api/tenant/v1/tenant-admins/export/{$job->public_id}/status");

            $response->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.job_id', $job->public_id)
                ->assertJsonPath('data.status', $status->name);
        }

        $response->assertJsonPath('data.error', 'Export failed.');
    }

    public function test_completed_export_can_be_downloaded(): void
    {
        $path = 'tenant_admin_exports/completed/tenant_admins.xlsx';
        Storage::disk('local')->put($path, 'xlsx-content');
        $job = $this->createJob($this->adminA, [
            'status' => TenantAdminExportJobStatus::COMPLETED->value,
            'storage_disk' => 'local',
            'file_path' => $path,
            'row_count' => 1,
            'completed_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        $this->actingAs($this->adminA, 'tenant-api')
            ->getJson("/api/tenant/v1/tenant-admins/export/{$job->public_id}/status")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.row_count', 1);

        $this->actingAs($this->adminA, 'tenant-api')
            ->get("/api/tenant/v1/tenant-admins/export/{$job->public_id}/download")
            ->assertOk()
            ->assertDownload('tenant_admins_export_'.$job->public_id.'.xlsx');
    }

    public function test_unfinished_export_download_answers_404(): void
    {
        $job = $this->createJob($this->adminA);

        $this->actingAs($this->adminA, 'tenant-api')
            ->getJson("/api/tenant/v1/tenant-admins/export/{$job->public_id}/download")
            ->assertNotFound();
    }

    public function test_another_tenants_job_answers_404_for_status_and_download(): void
    {
        $job = $this->createJob($this->adminA, [
            'status' => TenantAdminExportJobStatus::COMPLETED->value,
            'storage_disk' => 'local',
            'file_path' => 'tenant_admin_exports/private.xlsx',
            'completed_at' => now(),
            'expires_at' => now()->addHour(),
        ]);
        Storage::disk('local')->put($job->file_path, 'private-content');

        $this->actingAs($this->adminB, 'tenant-api')
            ->getJson("/api/tenant/v1/tenant-admins/export/{$job->public_id}/status")
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonMissing(['job_id' => $job->public_id]);

        $this->actingAs($this->adminB, 'tenant-api')
            ->getJson("/api/tenant/v1/tenant-admins/export/{$job->public_id}/download")
            ->assertNotFound();

        $this->getJson('/api/tenant/v1/tenant-admins/export/'.Str::uuid()->toString().'/status')
            ->assertNotFound();
    }

    public function test_platform_admin_job_with_same_id_is_not_visible_on_the_tenant_guard(): void
    {
        // Same numeric requester id, different guard: must not be owned.
        $job = TenantAdminExportJob::create([
            'public_id' => Str::uuid()->toString(),
            'type' => TenantAdminExportJobType::EXPORT->value,
            'status' => TenantAdminExportJobStatus::QUEUED->value,
            'requester_guard' => 'admin-api',
            'requester_id' => $this->adminA->id,
            'tenant_id' => $this->tenantA->id,
            'requested_at' => now(),
        ]);

        $this->actingAs($this->adminA, 'tenant-api')
            ->getJson("/api/tenant/v1/tenant-admins/export/{$job->public_id}/status")
            ->assertNotFound();
    }

    private function createJob(TenantAdmin $owner, array $overrides = []): TenantAdminExportJob
    {
        return TenantAdminExportJob::create(array_merge([
            'public_id' => Str::uuid()->toString(),
            'type' => TenantAdminExportJobType::EXPORT->value,
            'status' => TenantAdminExportJobStatus::QUEUED->value,
            'requester_guard' => 'tenant-api',
            'requester_id' => $owner->id,
            'tenant_id' => $owner->tenant_id,
            'requested_at' => now(),
        ], $overrides));
    }

    private function createTenantAdmin(Tenant $tenant, string $suffix, string $permissionType, ?array $permissions = null): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => $permissionType,
            'permissions' => $permissions,
        ]);
        $role->translateOrNew('en')->name = "Role {$suffix}";
        $role->save();

        $seed = crc32($suffix) % 1000;

        return TenantAdmin::create([
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
            'name' => "Tenant Admin {$suffix}",
            'username' => "tenant_admin_{$suffix}",
            'email' => "tenant-admin-{$suffix}@example.test",
            'phone' => sprintf('+3000000%03d', $seed),
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }

    public function test_export_worker_cannot_claim_or_fail_an_import_preview(): void
    {
        $preview = $this->createJob($this->adminA, ['type' => TenantAdminExportJobType::IMPORT_PREVIEW]);
        $this->adminA->update(['is_active' => false]);
        $worker = new ExportTenantAdminsJob($preview->public_id);
        $worker->handle();
        $worker->failed(new \RuntimeException('test'));
        $this->assertSame(TenantAdminExportJobStatus::QUEUED, $preview->fresh()->status);
    }

    public function test_export_worker_rechecks_the_requester_before_writing_a_file(): void
    {
        $job = $this->createJob($this->adminA);
        $this->adminA->update(['is_active' => false]);
        (new ExportTenantAdminsJob($job->public_id))->handle();

        $this->assertSame(TenantAdminExportJobStatus::FAILED, $job->fresh()->status);
        $this->assertSame('authorization_changed', $job->fresh()->failure_code);
        $this->assertNull($job->fresh()->file_path);
    }

    public function test_rejected_job_creation_does_not_queue_an_untracked_export(): void
    {
        Queue::fake();
        $events = TenantAdminExportJob::getEventDispatcher();
        TenantAdminExportJob::setEventDispatcher(clone $events);
        try {
            TenantAdminExportJob::creating(static fn () => false);
            $result = app(TenantAdminServiceInterface::class)->export(['tenantId' => $this->tenantA->id], 1000, $this->adminA->id, 'tenant-api');
            $this->assertFalse($result['success']);
            Queue::assertNotPushed(ExportTenantAdminsJob::class);
        } finally {
            TenantAdminExportJob::setEventDispatcher($events);
        }
    }

    public function test_export_never_includes_a_foreign_role_label(): void
    {
        $this->adminA->update(['role_id' => $this->adminB->role_id]);
        $requester = $this->createTenantAdmin($this->tenantA, 'requester', 'all');
        $job = $this->createJob($requester, ['status' => TenantAdminExportJobStatus::PROCESSING]);
        $export = new TenantAdminsExport($job);
        $row = $export->map($export->query()->findOrFail($this->adminA->id));
        $this->assertSame('N/A', $row[11]);
        foreach ([['search' => 'Role b'], ['roleId' => $this->adminB->role_id]] as $foreignFilter) {
            $job->filters_snapshot = $foreignFilter;
            $this->assertFalse($export->query()->exists());
        }
        $job->filters_snapshot = ['roleId' => $requester->role_id];
        $this->assertSame([$requester->id], $export->query()->pluck('id')->all());
        $this->assertNull($row[2]);
    }

    public function test_export_worker_writes_only_its_workspace_without_an_authenticated_http_request(): void
    {
        $job = $this->createJob($this->adminA, ['filters_snapshot' => ['tenantId' => $this->tenantB->id]]);
        (new ExportTenantAdminsJob($job->public_id))->handle();

        $job->refresh();
        $this->assertSame(TenantAdminExportJobStatus::COMPLETED, $job->status);
        $this->assertSame(1, $job->row_count);
        $sheet = IOFactory::load(Storage::disk('local')->path($job->file_path))->getActiveSheet();
        $this->assertSame(2, $sheet->getHighestDataRow());
        $this->assertSame($this->adminA->email, $sheet->getCell('F2')->getValue());
    }
}
