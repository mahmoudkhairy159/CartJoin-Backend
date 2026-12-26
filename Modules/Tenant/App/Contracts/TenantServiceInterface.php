<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Tenant\App\Enums\TenantExportJobType;

interface TenantServiceInterface extends BaseServiceInterface
{
    public function provisionFromAdmin(array $data, int $adminId, ?string $idempotencyKey): Model;

    public function updateWorkingHours(int $id, array $data);

    public function updateOwners(int $id, array $data);

    /**
     * Queue the tenants XLSX export on the `exports` queue (PERF-001) and
     * return a job-dispatch payload for status/download polling instead of
     * generating the workbook inline.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int, string>}
     */
    public function export(array $filters = [], int $chunkSize = 1000, ?int $requesterId = null): array;

    /**
     * Retrieve the status (and, once completed, a result reference) of a
     * previously queued export/import-preview job, scoped to the requester.
     */
    public function showExportJob(string $publicId, ?int $requesterId, TenantExportJobType $expectedType = TenantExportJobType::EXPORT): array;

    /**
     * Resolve the storage disk/path for a completed export job's workbook.
     */
    public function downloadExportJob(string $publicId, ?int $requesterId): array;

    /**
     * Dispatch the tenants import job.
     * Signature kept compatible with BaseServiceInterface::import().
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array;

    /**
     * Queue the tenants import dry-run preview on the `imports` queue
     * (PERF-001) instead of parsing the workbook inline.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true, ?int $requesterId = null): array;
}
