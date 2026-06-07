<?php

declare(strict_types=1);

namespace Modules\Admin\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Modules\Admin\App\Models\Role;
use Modules\Admin\App\Contracts\RoleServiceInterface;
use Modules\Admin\App\Repositories\RoleRepository;

class RoleService implements RoleServiceInterface
{
    public function __construct(
        private readonly RoleRepository $roleRepository
    ) {
    }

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
    public function getAllRoles(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return $this->roleRepository->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)->paginate($perPage);
    }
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
    public function getAllRolesWithoutPagination(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc',  array $withCount = []): \Illuminate\Database\Eloquent\Collection
    {
        return $this->roleRepository->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)->get();
    }

    /**
     * Create a new role
     *
     * @param array $data
     * @param int $createdBy
     * @return Role
     * @throws Exception
     */
    public function createRole(array $data, int $createdBy): Role
    {
        $data['created_by'] = $createdBy;
        if($data['permission_type'] == Role::PERMISSION_TYPE_ALL){
            $data['permissions'] = null;
        }

        return $this->roleRepository->create($data);
    }

    /**
     * Find role by ID
     *
     * @param int $id
     * @param array $with
     * @param array $selected
     * @param array $withCount
     * @return Role
     * @throws Exception
     */
    public function findRole(int $id, array $with = [], array $selected = [], array $withCount = []): Role
    {
        $role = $this->roleRepository->getOneById($id, $with, $selected, $withCount);

        if (!$role) {
            throw new Exception(__('app.not-found'), 404);
        }

        return $role;
    }

    /**
     * Update role
     *
     * @param array $data
     * @param int $id
     * @param int $updatedBy
     * @return Role
     * @throws Exception
     */
    public function updateRole(array $data, int $id, int $updatedBy): Role
    {
        $role = $this->findRole($id);

        $data['updated_by'] = $updatedBy;
        if($data['permission_type'] == Role::PERMISSION_TYPE_ALL){
            $data['permissions'] = null;
        }

        $this->roleRepository->update($data, $id);

        return $this->roleRepository->find($id);
    }

    /**
     * Delete role
     *
     * @param int $id
     * @return bool
     * @throws Exception
     */
    public function deleteRole(int $id): bool
    {
        $role = $this->findRole($id);

        return (bool) $this->roleRepository->delete($id);
    }

    /**
     * Find role by name
     *
     * @param string $name
     * @return Role|null
     */
    public function findByName(string $name): ?Role
    {
        return $this->roleRepository->findByName($name);
    }
}
