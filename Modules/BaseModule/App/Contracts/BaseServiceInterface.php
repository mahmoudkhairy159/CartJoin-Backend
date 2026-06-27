<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

interface BaseServiceInterface
{
    /**
     * Get all records with filters
     */
    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): LengthAwarePaginator;

    /**
     * Create a new record
     *
     * @throws \Exception
     */
    public function createOne(array $data): Model;

    /**
     * Find record by ID
     *
     * @throws \Exception
     */
    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): Model;

    /**
     * Update record
     *
     * @throws \Exception
     */
    public function updateOne(array $data, int $id): bool;

    /**
     * Delete record
     *
     * @throws \Exception
     */
    public function deleteOne(int $id): bool;

    public function export(array $filters = [], int $chunkSize = 1000);

    /**
     * Dispatch import job.
     * Implementations may add optional parameters (e.g. ?int $tenantId) after the base ones.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array;

    /**
     * Validate import without persisting (dry-run).
     * Implementations may add optional parameters (e.g. ?int $tenantId) after the base ones.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array;
}
