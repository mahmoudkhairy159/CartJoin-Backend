<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Admin\App\Models\Role;

interface RoleServiceInterface
{
    /**
     * Get all roles with filters
     */
    public function getAllRoles(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): LengthAwarePaginator;

    /**
     * Get all roles with filters
     */
    public function getAllRolesWithoutPagination(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = []): Collection;

    /**
     * Create a new role
     *
     * @throws \Exception
     */
    public function createRole(array $data, int $createdBy): Role;

    /**
     * Find role by ID
     *
     * @throws \Exception
     */
    public function findRole(int $id, array $with = [], array $selected = [], array $withCount = []): Role;

    /**
     * Update role
     *
     * @throws \Exception
     */
    public function updateRole(array $data, int $id, int $updatedBy): Role;

    /**
     * Delete role
     *
     * @throws \Exception
     */
    public function deleteRole(int $id): bool;

    /**
     * Find role by name
     */
    public function findByName(string $name): ?Role;
}
