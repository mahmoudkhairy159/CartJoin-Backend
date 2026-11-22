<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Vendor\App\Enums\VendorExportJobStatus as Status;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\Exports\VendorAdminsExport;
use Modules\VendorAdmin\App\Models\VendorStaffExportJob;
use Modules\VendorAdmin\App\Repositories\VendorAdminRepository;
use Modules\VendorAdmin\App\Services\VendorStaffExportService;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ExportVendorAdminsJob implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public int $uniqueFor = 86_400;

    public function __construct(public readonly string $jobId)
    {
        $this->onQueue('exports');
    }

    public function uniqueId(): string
    {
        return $this->jobId;
    }

    public function handle(VendorStaffExportService $exports, VendorAdminRepository $staff): void
    {
        $job = VendorStaffExportJob::query()->where('public_id', $this->jobId)->first();
        if ($job === null || $job->expires_at->isPast() || $job->status->isTerminal()) {
            return;
        }

        $job->update(['status' => Status::PROCESSING]);
        $disk = Storage::disk('local');
        try {
            $this->authorize($job, $exports);
            $filters = $job->filters;
            if ($job->vendor_id !== null) {
                $filters['vendorId'] = (int) $job->vendor_id;
            }
            $count = $staff->getVendorAdminsCountForExport($filters);
            if ($count < 1 || $count > VendorStaffExportService::MAX_ROWS) {
                $job->update(['status' => Status::FAILED]);

                return;
            }

            $export = new VendorAdminsExport($filters, (int) $job->chunk_size);
            if (! Excel::store($export, $job->artifactPath(), 'local', ExcelFormat::XLSX)) {
                throw new RuntimeException('Vendor staff export could not be stored.');
            }

            $this->authorize($job, $exports);
            $job->update(['status' => Status::COMPLETED, 'row_count' => $count]);
        } catch (VendorAdminPrivilegeDeniedException|HttpExceptionInterface) {
            $disk->delete($job->artifactPath());
            $job->update(['status' => Status::FAILED]);
        } catch (Throwable $exception) {
            $disk->delete($job->artifactPath());
            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        $job = VendorStaffExportJob::query()->where('public_id', $this->jobId)->first();
        if ($job && ! $job->status->isTerminal()) {
            Storage::disk('local')->delete($job->artifactPath());
            $job->update(['status' => Status::FAILED]);
        }
    }

    private function authorize(VendorStaffExportJob $job, VendorStaffExportService $exports): void
    {
        abort_if($job->expires_at->isPast(), 404);
        $exports->assertCurrentAccess((int) $job->requester_id, $job->vendor_id, $job->tenant_id);
    }
}
