<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Admin\App\Models\Admin;

interface AdminServiceInterface
{
    /**
     * Get all admins with filters
     *
     * @return Collection
     */
    public function getAllAdmins(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator;

    /**
     * Create a new admin
     *
     * @throws \Exception
     */
    public function createAdmin(array $data): Admin;

    /**
     * Find admin by ID
     *
     * @throws \Exception
     */
    public function findAdmin(int $id, array $with = [], array $selected = [], array $withCount = []): Admin;

    /**
     * Update admin
     *
     * @throws \Exception
     */
    public function updateAdmin(array $data, int $id): bool;

    /**
     * Delete admin
     *
     * @throws \Exception
     */
    public function deleteAdmin(int $id): bool;

    /**
     * Find admin by email
     */
    public function findByEmail(string $email): ?Admin;

    /**
     * Update admin login attempts
     */
    public function updateLoginAttempts(int $adminId, int $attempts, ?string $lastFailedAt = null): bool;

    /**
     * Reset admin login attempts
     */
    public function resetLoginAttempts(int $adminId): bool;

    /**
     * Block admin account
     */
    public function blockAdmin(int $adminId): bool;

    /**
     * Update admin password
     */
    public function updatePassword(int $adminId, string $password, ?string $rememberToken = null): bool;

    /**
     * Update authenticated admin profile
     *
     * @throws \Exception
     */
    public function updateProfile(array $data, int $adminId): Admin;

    /**
     * Deactivate admin
     */
    public function deactivateAdmin(int $adminId): bool;

    /**
     * Export admins directly and return file download
     *
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|array
     */
    public function exportAdmins(array $filters = [], int $chunkSize = 1000);

    /**
     * Dispatch import admins job.
     */
    public function importAdmins(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;

    /**
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImportAdmins(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500): array;
}
