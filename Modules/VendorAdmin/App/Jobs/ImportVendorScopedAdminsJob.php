<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Exception;
use Modules\Core\App\Contracts\QueueOperationReference;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Modules\VendorAdmin\App\Imports\VendorAdminsImport;

/**
 * TENANCY-001: the vendor-portal counterpart to {@see ImportVendorAdminsJob}.
 * Every row is force-scoped to `vendorId` (the authenticated vendor admin's
 * vendor, resolved at the HTTP boundary — never trusted from the request
 * body or the spreadsheet) instead of trusting the file's own vendor_id
 * column, so a vendor admin can never create, update, or move staff into
 * another vendor's organization through a bulk import.
 */
final class ImportVendorScopedAdminsJob implements QueueOperationReference, RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public int $maxExceptions = 3;

    // Audit metadata only. The authenticated vendor always scopes the import.
    private readonly ?int $tenantId;

    public function __construct(
        private readonly string $filePath,
        private readonly int $chunkSize,
        private readonly ?string $jobId,
        public readonly int $vendorId,
        private readonly bool $override = true,
        private readonly ?int $actorId = null,
        ?int $actorWorkspaceId = null,
    ) {
        $this->tenantId = $actorWorkspaceId;
        $this->onQueue('imports');
    }

    public function operationReference(): ?string
    {
        return $this->jobId;
    }

    public function handle(): void
    {
        if (! Storage::disk('local')->exists($this->filePath)) {
            throw new Exception("Import file not found: {$this->filePath}");
        }

        try {
            $import = new VendorAdminsImport($this->chunkSize, $this->override, $this->vendorId, $this->actorId ?? null, $this->tenantId ?? null);
            Excel::import($import, $this->filePath, 'local');

            // SEC-002: getStats() is already redacted at the point row errors
            // are captured (ProcessesVendorAdminImportRows), so no plaintext
            // password reaches this log call.
            Log::info('Vendor-scoped staff import completed.', [
                'job_id' => $this->jobId,
                'vendor_id' => $this->vendorId,
                'stats' => $import->getStats(),
            ]);
        } finally {
            Storage::disk('local')->delete($this->filePath);
        }
    }

    public function failed(Exception $exception): void
    {
        Log::error('Vendor-scoped staff import failed permanently.', [
            'job_id' => $this->jobId,
            'vendor_id' => $this->vendorId,
            'error' => $exception->getMessage(),
        ]);

        Storage::disk('local')->delete($this->filePath);
    }
}
