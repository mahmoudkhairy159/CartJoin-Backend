<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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
    public function findOneByTenantId(int $tenantId, int $id, array $with = [], array $selected = [], array $withCount = []);

    /**
     * Export tenant branches directly and return a file download (or error payload).
     * Declared here because Admin/TenantBranchController calls it on the
     * injected interface — the contract must list every method the Controller invokes.
     *
     * @return BinaryFileResponse|array
     */
    public function export(array $filters = [], int $chunkSize = 1000);

    /**
     * Dispatch tenant branches import job.
     * Signature kept compatible with BaseServiceInterface::import().
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array;

    /**
     * Validate tenant branches import without persisting (dry-run).
     * Signature kept compatible with BaseServiceInterface::validateImport().
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array;
}
