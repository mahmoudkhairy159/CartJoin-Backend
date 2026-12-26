<?php

declare(strict_types=1);

namespace Modules\User\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Enums\UserExportJobStatus;
use Modules\User\App\Enums\UserExportJobType;
use Modules\User\App\Jobs\GenerateUsersExportJob;
use Modules\User\App\Jobs\GenerateUsersImportPreviewJob;
use Modules\User\App\Models\UserExportJob;
use Modules\User\App\Services\UserService;
use Tests\TestCase;

final class UserSpreadsheetOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_an_identified_requester_can_retrieve_a_spreadsheet_receipt(): void
    {
        $service = app(UserService::class);
        $job = UserExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => UserExportJobType::EXPORT,
            'status' => UserExportJobStatus::QUEUED,
            'requester_id' => null,
            'requester_guard' => 'admin-api',
            'requested_at' => now(),
        ]);

        self::assertFalse($service->showExportJob($job->public_id, 'admin-api', null)['success']);
        $job->update(['requester_id' => 42]);
        self::assertFalse($service->showExportJob($job->public_id, 'admin-api', 41)['success']);
        self::assertTrue($service->showExportJob($job->public_id, 'admin-api', 42)['success']);
        self::assertFalse($service->showExportJob($job->public_id, 'tenant-api', 42)['success']);
        $job->update(['type' => UserExportJobType::CUSTOMER_PORTABILITY]);
        self::assertFalse($service->showExportJob($job->public_id, 'admin-api', 42)['success']);
    }

    public function test_import_preview_is_not_returned_by_the_export_status_operation(): void
    {
        $service = app(UserService::class);
        $job = UserExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => UserExportJobType::IMPORT_PREVIEW,
            'status' => UserExportJobStatus::QUEUED,
            'requester_id' => 42,
            'requester_guard' => 'admin-api',
            'requested_at' => now(),
        ]);

        self::assertFalse($service->showExportJob($job->public_id, 'admin-api', 42)['success']);
        self::assertTrue($service->showExportJob($job->public_id, 'admin-api', 42, UserExportJobType::IMPORT_PREVIEW)['success']);
    }

    public function test_a_cancelled_preview_receipt_leaves_no_private_upload_or_job(): void
    {
        Storage::fake('local');
        Queue::fake();
        UserExportJob::creating(static fn () => false);
        $result = app(UserService::class)->validateImport(UploadedFile::fake()->create('staff.xlsx', 2), requesterId: 42);
        self::assertFalse($result['success']);
        self::assertSame([], Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_workers_cannot_claim_or_fail_a_different_operation(): void
    {
        Storage::fake('local');
        $job = UserExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => UserExportJobType::EXPORT,
            'status' => UserExportJobStatus::QUEUED,
            'requester_id' => 42,
            'requester_guard' => 'admin-api',
            'requested_at' => now(),
        ]);
        $preview = new GenerateUsersImportPreviewJob($job->public_id, 'untouched.xlsx', 10, null, true);
        $preview->failed(new \RuntimeException);
        self::assertSame(UserExportJobStatus::QUEUED, $job->refresh()->status);
        $preview->handle();
        self::assertSame(UserExportJobStatus::QUEUED, $job->refresh()->status);

        $job->update(['type' => UserExportJobType::IMPORT_PREVIEW]);
        $export = new GenerateUsersExportJob($job->public_id);
        $export->failed(new \RuntimeException);
        $export->handle();
        self::assertSame(UserExportJobStatus::QUEUED, $job->refresh()->status);
    }

    public function test_customer_export_is_denied_after_requester_loses_store_wide_access(): void
    {
        Storage::fake('local');
        config(['user.export_disk' => 'local']);
        $store = Tenant::factory()->create(['is_active' => 1]);
        $role = TenantRole::create(['tenant_id' => $store->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $actor = TenantAdmin::create([
            'tenant_id' => $store->id, 'role_id' => $role->id, 'name' => 'Store admin', 'username' => 'store_admin',
            'email' => 'store-admin@example.test', 'phone' => '+3000000902', 'password' => 'Sup3rSecret!1', 'is_active' => 1,
        ]);
        $job = UserExportJob::create([
            'public_id' => (string) Str::uuid(), 'type' => UserExportJobType::EXPORT,
            'status' => UserExportJobStatus::QUEUED, 'tenant_id' => $store->id,
            'requester_guard' => 'tenant-api', 'requester_id' => $actor->id, 'requested_at' => now(),
        ]);
        $actor->forceFill(['branch_access_restricted' => true])->save();
        try {
            (new GenerateUsersExportJob($job->public_id))->handle();
            self::fail('The worker must reject reduced access.');
        } catch (\RuntimeException $e) {
            self::assertStringStartsWith('User export failed.', $e->getMessage());
        }
        self::assertSame([], Storage::disk('local')->allFiles());
        self::assertNull($job->refresh()->file_path);
    }
}
