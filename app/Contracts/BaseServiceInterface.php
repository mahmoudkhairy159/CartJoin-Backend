<?php

declare(strict_types=1);

namespace App\Contracts;

use Illuminate\Database\Eloquent\Model;

interface BaseServiceInterface
{
    /**
     * Get all records with filters
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator;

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
     */
    public function import(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;

    /**
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImport(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;
}
