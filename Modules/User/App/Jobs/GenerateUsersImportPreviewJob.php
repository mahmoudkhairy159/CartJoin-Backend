<?php

declare(strict_types=1);

namespace Modules\User\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use App\Support\ImportPreviewResponse;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Modules\User\App\Enums\UserExportJobStatus;
use Modules\User\App\Imports\UsersImportPreview;
use Modules\User\App\Models\UserExportJob;
use Throwable;

/**
 * PERF-001: parses the uploaded workbook for the import dry-run preview on
 * the `imports` queue instead of inside the request.
 */
final class GenerateUsersImportPreviewJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        public readonly string $publicId,
        private readonly string $filePath,
        private readonly int $chunkSize,
        private readonly ?int $tenantId,
        private readonly bool $override,
    ) {
        $this->onQueue((string) config('user.queues.imports', 'imports'));
    }

    public function handle(): void
    {
        $lock = Cache::lock(static::class.':'.$this->publicId, $this->timeout + 30);
        if (! $lock->get()) {
            return;
        }

        try {
            $this->generate();
        } finally {
            $lock->release();
        }
    }

    private function generate(): void
    {
        $job = DB::transaction(function (): ?UserExportJob {
            $locked = UserExportJob::query()
                ->where('public_id', $this->publicId)
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->status->isTerminal()) {
                return null;
            }

            $locked->update(['status' => UserExportJobStatus::PROCESSING->value, 'started_at' => now()]);

            return $locked;
        });

        if ($job === null) {
            return;
        }

        if ($job->requester_guard === 'tenant-api') {
            $job->update(['status' => UserExportJobStatus::FAILED->value, 'failure_code' => 'central_identity_restricted',
                'error_message' => 'Customer identity imports are platform-only.']);
            Storage::disk('local')->delete($this->filePath);

            return;
        }

        try {
            if (! Storage::disk('local')->exists($this->filePath)) {
                throw new \RuntimeException("Import file not found: {$this->filePath}");
            }

            $import = new UsersImportPreview($this->chunkSize, $this->tenantId, $this->override);
            Excel::import($import, $this->filePath, 'local');

            $job->update([
                'status' => UserExportJobStatus::COMPLETED->value,
                'stats_snapshot' => ImportPreviewResponse::fromImportStats($import->getStats()),
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('user.export_job_expiry_hours', 24)),
            ]);
        } catch (Throwable $e) {
            Log::error('User import preview failed.', [
                'public_id' => $job->public_id,
                'exception_type' => $e::class,
            ]);

            throw new \RuntimeException('User import preview failed. Reference '.$job->public_id);
        }

        Storage::disk('local')->delete($this->filePath);
    }

    public function failed(Throwable $exception): void
    {
        UserExportJob::query()
            ->where('public_id', $this->publicId)
            ->whereIn('status', [UserExportJobStatus::QUEUED->value, UserExportJobStatus::PROCESSING->value])
            ->update([
                'status' => UserExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => __('basemodule::app.something-went-wrong'),
            ]);

        Storage::disk('local')->delete($this->filePath);
    }
}
