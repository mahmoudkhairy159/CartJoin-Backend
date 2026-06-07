<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Admin\App\Models\Role;

interface RoleServiceInterface
{
    /**
     * Get all roles with filters
     *
     * @param array $filters
     * @param array $with
     * @param array $selected
     * @param string|null $sortBy
     * @param string $sortDirection
     * @param $perPage
     * @param array $withCount
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getAllRoles(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator;
    /**
     * Get all roles with filters
     *
     * @param array $filters
     * @param array $with
     * @param array $selected
     * @param string|null $sortBy
     * @param string $sortDirection
     * @param array $withCount
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getAllRolesWithoutPagination(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc',  array $withCount = []): \Illuminate\Database\Eloquent\Collection;
    /**
     * Create a new role
     *
     * @param array $data
     * @param int $createdBy
     * @return Role
     * @throws \Exception
     */
    public function createRole(array $data, int $createdBy): Role;

    /**
     * Find role by ID
     *
     * @param int $id
     * @param array $with
     * @param array $selected
     * @param array $withCount
     * @return Role
     * @throws \Exception
     */
    public function findRole(int $id, array $with = [], array $selected = [], array $withCount = []): Role;

    /**
     * Update role
     *
     * @param array $data
     * @param int $id
     * @param int $updatedBy
     * @return Role
     * @throws \Exception
     */
    public function updateRole(array $data, int $id, int $updatedBy): Role;

    /**
     * Delete role
     *
     * @param int $id
     * @return bool
     * @throws \Exception
     */
    public function deleteRole(int $id): bool;

    /**
     * Find role by name
     *
     * @param string $name
     * @return Role|null
     */
    public function findByName(string $name): ?Role;
}
