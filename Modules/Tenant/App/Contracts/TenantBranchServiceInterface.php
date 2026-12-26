<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Tenant\App\Enums\TenantBranchExportJobType;
use Modules\Tenant\App\Enums\TenantBranchStatus;

interface TenantBranchServiceInterface extends BaseServiceInterface
{
    /**
     * Paginated list of branches scoped to a single tenant.
     *
     * Used by the admin controller's `getByTenantId` action (cross-tenant
     * browsing) and the public user controller's `index` (a required,
     * validated tenant identifier — REQ-027-003). The tenant-guard controller
     * uses `getAll()` with `indexFilters()` forcing its own tenant_id instead.
     */
    public function getByTenantId(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): LengthAwarePaginator;

    /**
     * Find one branch scoped to a tenant, or null (caller reports 404).
     *
     * Central to tenant isolation: a foreign-tenant branch resolves to null.
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = [], array $selected = [], array $withCount = [], ?TenantBranchStatus $status = null);

    public function removalPreview(int $id, ?int $tenantId): array;

    public function transition(int $id, ?int $tenantId, array $changes, Model $actor): Model;

    public function remove(int $id, ?int $tenantId, ?Model $actor = null): bool;

    /**
     * Queue the tenant branches XLSX export on the `exports` queue (PERF-001)
     * and return a job-dispatch payload for status/download polling instead
     * of generating the workbook inline.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int, string>}
     */
    public function export(array $filters = [], int $chunkSize = 1000, ?int $requesterId = null): array;

    /**
     * Retrieve the status (and, once completed, a result reference) of a
     * previously queued export/import-preview job, scoped to the requester.
     */
    public function showExportJob(string $publicId, ?int $requesterId, TenantBranchExportJobType $expectedType = TenantBranchExportJobType::EXPORT): array;

    /**
     * Resolve the storage disk/path for a completed export job's workbook.
     */
    public function downloadExportJob(string $publicId, ?int $requesterId): array;

    /**
     * Dispatch tenant branches import job.
     * Signature kept compatible with BaseServiceInterface::import().
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array;

    /**
     * Queue the tenant branches import dry-run preview on the `imports`
     * queue (PERF-001) instead of parsing the workbook inline.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true, ?int $requesterId = null): array;
}
