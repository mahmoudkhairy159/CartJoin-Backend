<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Exception;
use Modules\Core\App\Contracts\QueueOperationReference;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Vendor\App\Imports\VendorsImport;

class ImportVendorsJob implements QueueOperationReference, RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public int $maxExceptions = 3;

    public function __construct(
        private readonly string $filePath,
        private readonly int $chunkSize = 500,
        private readonly ?string $jobId = null,
        private readonly bool $override = true,
        private readonly ?int $requesterId = null,
    ) {}

    public function operationReference(): ?string
    {
        return $this->jobId;
    }

    public function handle(): void
    {
        $requester = isset($this->requesterId) ? Auth::guard('admin-api')->getProvider()->retrieveById($this->requesterId) : null;
        if (! $requester || ! $requester->is_active || $requester->blocked || ! $requester->hasPermission('vendors.import')) {
            $this->cleanupFile();
            $this->fail(new AuthorizationException('Vendor import access was revoked.'));

            return;
        }

        $this->logJobStart();

        try {
            $this->validateFile();
            $stats = $this->processImport();
            app(AuditLogServiceInterface::class)->recordTransactional(null, 'vendor.bulk_import_completed', $requester, [
                'job_id' => $this->jobId,
                'created' => $stats['created'],
                'updated' => $stats['updated'],
                'failed' => $stats['failed'],
            ], $requester);
            $this->logJobSuccess($stats);
            $this->cleanupFile();
        } catch (ValidationException $e) {
            $this->handleValidationException($e);
            throw $e;
        } catch (Exception $e) {
            $this->logJobError($e);
            throw $e;
        }
    }

    private function validateFile(): void
    {
        if (! Storage::disk('local')->exists($this->filePath)) {
            throw new Exception("Import file not found: {$this->filePath}");
        }
    }

    private function processImport(): array
    {
        $import = new VendorsImport($this->chunkSize, $this->override);
        Excel::import($import, $this->filePath, 'local');

        return $import->getStats();
    }

    private function logJobStart(): void
    {
        Log::info('Starting vendors import job', [
            'job_id' => $this->jobId,
            'file_path' => $this->filePath,
            'chunk_size' => $this->chunkSize,
        ]);
    }

    private function logJobSuccess(array $stats): void
    {
        Log::info('Vendors import completed successfully', [
            'job_id' => $this->jobId,
            'file_path' => $this->filePath,
            'created' => $stats['created'],
            'updated' => $stats['updated'],
            'failed' => $stats['failed'],
        ]);

        if ($stats['failed'] > 0) {
            Log::warning('Some vendors failed to import', [
                'job_id' => $this->jobId,
                'failed_count' => $stats['failed'],
            ]);
        }
    }

    private function handleValidationException(ValidationException $e): void
    {
        Log::error('Excel validation errors during vendors import', [
            'job_id' => $this->jobId,
            'errors' => $e->errors(),
            'file_path' => $this->filePath,
        ]);
    }

    private function logJobError(Exception $e): void
    {
        Log::error('Vendors import job failed', [
            'job_id' => $this->jobId,
            'error' => $e->getMessage(),
            'file_path' => $this->filePath,
            'attempt' => $this->attempts(),
        ]);
    }

    private function cleanupFile(): void
    {
        if (Storage::disk('local')->exists($this->filePath)) {
            Storage::disk('local')->delete($this->filePath);
        }
    }

    public function failed(Exception $exception): void
    {
        Log::error('Vendors import job failed permanently', [
            'job_id' => $this->jobId,
            'error' => $exception->getMessage(),
            'file_path' => $this->filePath,
            'final_attempt' => $this->attempts(),
        ]);
        $this->cleanupFile();
    }

    public function retryUntil(): \DateTime
    {
        return now()->addMinutes(30)->toDateTime();
    }

    public function backoff(): array
    {
        return [30, 60, 120];
    }
}
