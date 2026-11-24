<?php

declare(strict_types=1);

namespace Modules\User\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Modules\Core\App\Contracts\QueueOperationReference;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Tenant\App\Models\Tenant;
use RuntimeException;

final class ImportUsersJob implements QueueOperationReference, RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        private readonly string $filePath,
        private readonly int $chunkSize = 500,
        private readonly ?string $jobId = null,
        private readonly bool $override = true,
    ) {
        $this->onQueue('imports');
    }

    public function operationReference(): ?string
    {
        return $this->jobId;
    }

    public function handle(): void
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($this->filePath)) {
            throw new RuntimeException("Import file not found: {$this->filePath}");
        }

        $jobId = $this->jobId ?? Str::uuid()->toString();
        $extension = pathinfo($this->filePath, PATHINFO_EXTENSION);

        Tenant::withoutActiveScope()
            ->where('is_active', 1)
            ->select('id')
            ->orderBy('id')
            ->eachById(function (Tenant $tenant) use ($disk, $extension, $jobId): void {
                $copy = 'imports/users/'.$jobId.'/tenant-'.$tenant->id.($extension === '' ? '' : '.'.$extension);
                $disk->makeDirectory(dirname($copy));
                if (! $disk->copy($this->filePath, $copy)) {
                    throw new RuntimeException("Unable to create tenant import copy for tenant {$tenant->id}.");
                }

                ImportTenantUsersJob::dispatch(
                    $copy,
                    $this->chunkSize,
                    $jobId,
                    (int) $tenant->id,
                    $this->override,
                    true,
                    true,
                )->onQueue('imports');
            });

        $disk->delete($this->filePath);
    }
}
