<?php

namespace Modules\Tenant\App\Contracts;

use Illuminate\Http\UploadedFile;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface TenantServiceInterface extends BaseServiceInterface
{
    public function updateWorkingHours(int $id, array $data);

    public function updateOwners(int $id, array $data);

    public function toggleIsActive(int $id): bool;

    /**
     * Dispatch tenant import job.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function import(UploadedFile $file, int $chunkSize = 500, bool $override = true): array;

    /**
     * Validate tenant import without persisting (dry-run).
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 500, bool $override = true): array;
}
