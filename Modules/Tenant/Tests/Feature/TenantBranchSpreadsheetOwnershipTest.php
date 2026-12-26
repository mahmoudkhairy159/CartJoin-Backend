<?php

declare(strict_types=1);

namespace Modules\Tenant\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Tenant\App\Enums\TenantBranchExportJobStatus;
use Modules\Tenant\App\Enums\TenantBranchExportJobType;
use Modules\Tenant\App\Jobs\GenerateTenantBranchesExportJob;
use Modules\Tenant\App\Jobs\GenerateTenantBranchesImportPreviewJob;
use Modules\Tenant\App\Models\TenantBranchExportJob;
use Modules\Tenant\App\Services\TenantBranchService;
use Tests\TestCase;

final class TenantBranchSpreadsheetOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_an_identified_requester_can_retrieve_a_spreadsheet_receipt(): void
    {
        $service = app(TenantBranchService::class);
        $job = TenantBranchExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => TenantBranchExportJobType::EXPORT,
            'status' => TenantBranchExportJobStatus::QUEUED,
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
        $service = app(TenantBranchService::class);
        $job = TenantBranchExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => TenantBranchExportJobType::IMPORT_PREVIEW,
            'status' => TenantBranchExportJobStatus::QUEUED,
            'requester_id' => 42,
            'requested_at' => now(),
        ]);

        self::assertFalse($service->showExportJob($job->public_id, 42)['success']);
        self::assertTrue($service->showExportJob($job->public_id, 42, TenantBranchExportJobType::IMPORT_PREVIEW)['success']);
    }

    public function test_a_cancelled_preview_receipt_leaves_no_private_upload_or_job(): void
    {
        Storage::fake('local');
        Queue::fake();
        TenantBranchExportJob::creating(static fn () => false);
        $result = app(TenantBranchService::class)->validateImport(UploadedFile::fake()->create('staff.xlsx', 2), requesterId: 42);
        self::assertFalse($result['success']);
        self::assertSame([], Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_workers_cannot_claim_or_fail_a_different_operation(): void
    {
        Storage::fake('local');
        $job = TenantBranchExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => TenantBranchExportJobType::EXPORT,
            'status' => TenantBranchExportJobStatus::QUEUED,
            'requester_id' => 42,
            'requested_at' => now(),
        ]);
        $preview = new GenerateTenantBranchesImportPreviewJob($job->public_id, 'untouched.xlsx', 10, true);
        $preview->failed(new \RuntimeException);
        self::assertSame(TenantBranchExportJobStatus::QUEUED, $job->refresh()->status);
        $preview->handle();
        self::assertSame(TenantBranchExportJobStatus::QUEUED, $job->refresh()->status);

        $job->update(['type' => TenantBranchExportJobType::IMPORT_PREVIEW]);
        $export = new GenerateTenantBranchesExportJob($job->public_id);
        $export->failed(new \RuntimeException);
        $export->handle();
        self::assertSame(TenantBranchExportJobStatus::QUEUED, $job->refresh()->status);
    }
}
