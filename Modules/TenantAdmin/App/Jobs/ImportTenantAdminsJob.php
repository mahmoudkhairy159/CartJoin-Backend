<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Jobs;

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
use Modules\TenantAdmin\App\Services\TenantStaffPolicy;
use RuntimeException;
use Throwable;

final class ImportTenantAdminsJob implements QueueOperationReference, RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;


    public function __construct(
        private readonly string $filePath,
        private readonly int $chunkSize = 500,
        private readonly ?string $jobId = null,
        private readonly bool $override = true,
        private readonly ?int $platformActorId = null,
    ) {
        $this->onQueue('imports');
    }

    public function operationReference(): ?string
    {
        return $this->jobId;
    }

    public function handle(): void
    {
        app(TenantStaffPolicy::class)->platformActor($this->platformActorId ?? 0, 'tenant-admins.import');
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
                $copy = 'imports/tenant-admins/'.$jobId.'/tenant-'.$tenant->id.($extension === '' ? '' : '.'.$extension);
                $disk->makeDirectory(dirname($copy));
                if (! $disk->copy($this->filePath, $copy)) {
                    throw new RuntimeException("Unable to create tenant-admin import copy for tenant {$tenant->id}.");
                }

                // ARCH-001: explicit onQueue on the fan-out dispatch too, so no
                // tenant-scoped child job can silently land on `default`.
                ImportTenantScopedAdminsJob::dispatch(
                    $copy,
                    $this->chunkSize,
                    $jobId,
                    (int) $tenant->id,
                    $this->override,
                    true,
                    platformActorId: $this->platformActorId,
                )->onQueue('imports');
            });

        $disk->delete($this->filePath);
    }

    public function failed(Throwable $exception): void
    {
        Storage::disk('local')->delete($this->filePath);
    }
}
