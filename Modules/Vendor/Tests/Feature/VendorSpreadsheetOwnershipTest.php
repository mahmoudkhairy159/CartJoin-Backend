<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Vendor\App\Enums\VendorExportJobStatus;
use Modules\Vendor\App\Enums\VendorExportJobType;
use Modules\Vendor\App\Jobs\GenerateVendorsExportJob;
use Modules\Vendor\App\Jobs\GenerateVendorsImportPreviewJob;
use Modules\Vendor\App\Models\VendorExportJob;
use Modules\Vendor\App\Services\VendorService;
use Tests\TestCase;

final class VendorSpreadsheetOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_an_identified_requester_can_retrieve_a_spreadsheet_receipt(): void
    {
        $service = app(VendorService::class);
        $job = VendorExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => VendorExportJobType::EXPORT,
            'status' => VendorExportJobStatus::QUEUED,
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
        $service = app(VendorService::class);
        $job = VendorExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => VendorExportJobType::IMPORT_PREVIEW,
            'status' => VendorExportJobStatus::QUEUED,
            'requester_id' => 42,
            'requested_at' => now(),
        ]);

        self::assertFalse($service->showExportJob($job->public_id, 42)['success']);
        self::assertTrue($service->showExportJob($job->public_id, 42, VendorExportJobType::IMPORT_PREVIEW)['success']);
    }

    public function test_a_cancelled_preview_receipt_leaves_no_private_upload_or_job(): void
    {
        Storage::fake('local');
        Queue::fake();
        VendorExportJob::creating(static fn () => false);
        $result = app(VendorService::class)->validateImport(UploadedFile::fake()->create('staff.xlsx', 2), requesterId: 42);
        self::assertFalse($result['success']);
        self::assertSame([], Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_workers_cannot_claim_or_fail_a_different_operation(): void
    {
        Storage::fake('local');
        $job = VendorExportJob::create([
            'public_id' => (string) Str::uuid(),
            'type' => VendorExportJobType::EXPORT,
            'status' => VendorExportJobStatus::QUEUED,
            'requester_id' => 42,
            'requested_at' => now(),
        ]);
        $preview = new GenerateVendorsImportPreviewJob($job->public_id, 'untouched.xlsx', 10, true);
        $preview->failed(new \RuntimeException);
        self::assertSame(VendorExportJobStatus::QUEUED, $job->refresh()->status);
        $preview->handle();
        self::assertSame(VendorExportJobStatus::QUEUED, $job->refresh()->status);

        $job->update(['type' => VendorExportJobType::IMPORT_PREVIEW]);
        $export = new GenerateVendorsExportJob($job->public_id);
        $export->failed(new \RuntimeException);
        $export->handle();
        self::assertSame(VendorExportJobStatus::QUEUED, $job->refresh()->status);
    }
}
