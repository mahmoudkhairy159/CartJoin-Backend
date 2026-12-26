<?php

declare(strict_types=1);

namespace Modules\Admin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Admin\App\Enums\AdminExportJobStatus;
use Modules\Admin\App\Enums\AdminExportJobType;
use Modules\Admin\App\Jobs\GenerateAdminsExportJob;
use Modules\Admin\App\Jobs\GenerateAdminsImportPreviewJob;
use Modules\Admin\App\Models\AdminExportJob;
use Modules\Admin\App\Services\AdminService;
use Tests\TestCase;

final class AdminSpreadsheetOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_an_identified_requester_can_retrieve_a_spreadsheet_receipt(): void
    {
        $service = app(AdminService::class);
        $job = AdminExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => AdminExportJobType::EXPORT,
            'status' => AdminExportJobStatus::QUEUED,
            'requester_id' => null,
            'requested_at' => now(),
        ]);

        self::assertFalse($service->showExportJob($job->public_id, null)['success']);
        $job->update(['requester_id' => 42]);
        self::assertFalse($service->showExportJob($job->public_id, 41)['success']);
        self::assertTrue($service->showExportJob($job->public_id, 42)['success']);

    }

    public function test_import_preview_is_not_returned_by_the_export_status_operation(): void
    {
        $service = app(AdminService::class);
        $job = AdminExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => AdminExportJobType::IMPORT_PREVIEW,
            'status' => AdminExportJobStatus::QUEUED,
            'requester_id' => 42,
            'requested_at' => now(),
        ]);

        self::assertFalse($service->showExportJob($job->public_id, 42)['success']);
        self::assertTrue($service->showExportJob($job->public_id, 42, AdminExportJobType::IMPORT_PREVIEW)['success']);
    }

    public function test_a_cancelled_preview_receipt_leaves_no_private_upload_or_job(): void
    {
        Storage::fake('local');
        Queue::fake();
        AdminExportJob::creating(static fn () => false);
        $result = app(AdminService::class)->validateImport(UploadedFile::fake()->create('staff.xlsx', 2), requesterId: 42);
        self::assertFalse($result['success']);
        self::assertSame([], Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_workers_cannot_claim_or_fail_a_different_operation(): void
    {
        Storage::fake('local');
        $job = AdminExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => AdminExportJobType::EXPORT,
            'status' => AdminExportJobStatus::QUEUED,
            'requester_id' => 42,
            'requested_at' => now(),
        ]);
        $preview = new GenerateAdminsImportPreviewJob($job->public_id, 'untouched.xlsx', 10, true);
        $preview->failed(new \RuntimeException);
        self::assertSame(AdminExportJobStatus::QUEUED, $job->refresh()->status);
        $preview->handle();
        self::assertSame(AdminExportJobStatus::QUEUED, $job->refresh()->status);

        $job->update(['type' => AdminExportJobType::IMPORT_PREVIEW]);
        $export = new GenerateAdminsExportJob($job->public_id);
        $export->failed(new \RuntimeException);
        $export->handle();
        self::assertSame(AdminExportJobStatus::QUEUED, $job->refresh()->status);
    }
}
