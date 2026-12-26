<?php

declare(strict_types=1);

namespace Modules\Tenant\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Tenant\App\Enums\TenantExportJobStatus;
use Modules\Tenant\App\Enums\TenantExportJobType;
use Modules\Tenant\App\Jobs\GenerateTenantsExportJob;
use Modules\Tenant\App\Jobs\GenerateTenantsImportPreviewJob;
use Modules\Tenant\App\Models\TenantExportJob;
use Modules\Tenant\App\Services\TenantService;
use Tests\TestCase;

final class TenantSpreadsheetOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_an_identified_requester_can_retrieve_a_spreadsheet_receipt(): void
    {
        $service = app(TenantService::class);
        $job = TenantExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => TenantExportJobType::EXPORT,
            'status' => TenantExportJobStatus::QUEUED,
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
        $service = app(TenantService::class);
        $job = TenantExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => TenantExportJobType::IMPORT_PREVIEW,
            'status' => TenantExportJobStatus::QUEUED,
            'requester_id' => 42,
            'requested_at' => now(),
        ]);

        self::assertFalse($service->showExportJob($job->public_id, 42)['success']);
        self::assertTrue($service->showExportJob($job->public_id, 42, TenantExportJobType::IMPORT_PREVIEW)['success']);
    }

    public function test_a_cancelled_preview_receipt_leaves_no_private_upload_or_job(): void
    {
        Storage::fake('local');
        Queue::fake();
        TenantExportJob::creating(static fn () => false);
        $result = app(TenantService::class)->validateImport(UploadedFile::fake()->create('staff.xlsx', 2), requesterId: 42);
        self::assertFalse($result['success']);
        self::assertSame([], Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_workers_cannot_claim_or_fail_a_different_operation(): void
    {
        Storage::fake('local');
        $job = TenantExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => TenantExportJobType::EXPORT,
            'status' => TenantExportJobStatus::QUEUED,
            'requester_id' => 42,
            'requested_at' => now(),
        ]);
        $preview = new GenerateTenantsImportPreviewJob($job->public_id, 'untouched.xlsx', 10, true);
        $preview->failed(new \RuntimeException);
        self::assertSame(TenantExportJobStatus::QUEUED, $job->refresh()->status);
        $preview->handle();
        self::assertSame(TenantExportJobStatus::QUEUED, $job->refresh()->status);

        $job->update(['type' => TenantExportJobType::IMPORT_PREVIEW]);
        $export = new GenerateTenantsExportJob($job->public_id);
        $export->failed(new \RuntimeException);
        $export->handle();
        self::assertSame(TenantExportJobStatus::QUEUED, $job->refresh()->status);
    }
}
