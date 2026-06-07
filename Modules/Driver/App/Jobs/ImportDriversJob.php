<?php

declare(strict_types=1);

namespace Modules\Driver\App\Jobs;

use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException;
use Modules\Driver\App\Imports\DriversImport;

class ImportDriversJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900; // 15 minutes timeout

    public int $tries = 2; // Allow one retry

    public int $maxExceptions = 3;

    public function __construct(
        private readonly string $filePath,
        private readonly int $chunkSize = 500,
        private readonly ?string $jobId = null,
        private readonly bool $override = true,
    ) {}

    public function handle(): void
    {
        $this->logJobStart();

        try {
            $this->validateFile();
            $stats = $this->processImport();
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
        $import = new DriversImport($this->chunkSize, $this->override);

        Excel::import($import, $this->filePath, 'local');

        return $import->getStats();
    }

    private function logJobStart(): void
    {
        Log::info('Starting drivers import job', [
            'job_id' => $this->jobId,
            'file_path' => $this->filePath,
            'chunk_size' => $this->chunkSize,
        ]);
    }

    private function logJobSuccess(array $stats): void
    {
        Log::info('Drivers import completed successfully', [
            'job_id' => $this->jobId,
            'file_path' => $this->filePath,
            'stats' => $stats,
        ]);

        if ($stats['failed'] > 0) {
            Log::warning('Some drivers failed to import', [
                'job_id' => $this->jobId,
                'failed_count' => $stats['failed'],
                'error_details' => array_slice($stats['errors'], 0, 10), // Limit error logging
            ]);
        }
    }

    private function handleValidationException(ValidationException $e): void
    {
        Log::error('Excel validation errors during import', [
            'job_id' => $this->jobId,
            'errors' => $e->errors(),
            'file_path' => $this->filePath,
        ]);
    }

    private function logJobError(Exception $e): void
    {
        Log::error('Drivers import job failed', [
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
        Log::error('Drivers import job failed permanently', [
            'job_id' => $this->jobId,
            'error' => $exception->getMessage(),
            'file_path' => $this->filePath,
            'final_attempt' => $this->attempts(),
        ]);

        $this->cleanupFile();
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    public function backoff(): array
    {
        return [60, 180]; // 1 minute, 3 minutes
    }
}
