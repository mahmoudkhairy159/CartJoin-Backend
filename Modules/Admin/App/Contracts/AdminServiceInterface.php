<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

use Illuminate\Http\UploadedFile;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface AdminServiceInterface extends BaseServiceInterface
{
    public function findByEmail(string $email): ?Admin;

    public function block(int $adminId): bool;

    public function toggleIsActive(int $adminId): bool;

    /**
     * Dispatch admin import job.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function import(UploadedFile $file, int $chunkSize = 500, bool $override = true): array;

    /**
     * Validate admin import without persisting (dry-run).
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 500, bool $override = true): array;
}
