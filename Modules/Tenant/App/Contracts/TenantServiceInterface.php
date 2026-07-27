<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Illuminate\Http\UploadedFile;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

interface TenantServiceInterface extends BaseServiceInterface
{
    public function updateWorkingHours(int $id, array $data);

    public function updateOwners(int $id, array $data);

    public function toggleIsActive(int $id): bool;

    /**
     * Export tenants directly and return a file download (or error payload).
     * Declared here because Admin/TenantController calls it on the injected
     * interface — the contract must list every method the Controller invokes.
     *
     * @return BinaryFileResponse|array
     */
    public function export(array $filters = [], int $chunkSize = 1000);

    /**
     * Dispatch the tenants import job.
     * Signature kept compatible with BaseServiceInterface::import().
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array;

    /**
     * Validate the tenants import without persisting (dry-run).
     * Signature kept compatible with BaseServiceInterface::validateImport().
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array;
}
