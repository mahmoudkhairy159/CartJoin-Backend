<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\VendorAdmin\App\Contracts\VendorRoleServiceInterface;
use Modules\VendorAdmin\App\Enums\VendorRolePermissionType;
use Modules\VendorAdmin\App\Models\VendorRole;
use Modules\VendorAdmin\App\Repositories\VendorRoleRepository;

class VendorRoleService extends BaseService implements VendorRoleServiceInterface
{
    public function __construct(
        private readonly VendorRoleRepository $vendorRoleRepository
    ) {
        $this->model = new VendorRole;
    }

    protected function getRepository(): CustomBaseRepository
    {
        return $this->vendorRoleRepository;
    }

    public function getAllWithoutPagination(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Collection {
        return $this->vendorRoleRepository
            ->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->get();
    }

    /**
     * @throws Exception
     */
    public function createOne(array $data): VendorRole
    {
        $data = $this->normalizePermissions($data);

        $record = $this->vendorRoleRepository->createOne($data);

        if (! $record) {
            throw new Exception(__('basemodule::app.create-failed'));
        }

        return $record;
    }

    /**
     * @throws Exception
     */
    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): VendorRole
    {
        $role = $this->vendorRoleRepository->getOneById($id, $with, $selected, $withCount);

        if (! $role) {
            throw new Exception(__('basemodule::app.not-found'), 404);
        }

        return $role;
    }

    /**
     * @throws Exception
     */
    public function updateOne(array $data, int $id): bool
    {
        $this->findOneById($id);

        $data = $this->normalizePermissions($data);

        $updated = $this->vendorRoleRepository->updateOne($data, $id);

        if (! $updated) {
            throw new Exception(__('basemodule::app.update-failed'));
        }

        return (bool) $updated;
    }

    /**
     * @throws Exception
     */
    public function deleteOne(int $id): bool
    {
        $this->findOneById($id);

        $deleted = $this->vendorRoleRepository->deleteOne($id);

        if (! $deleted) {
            throw new Exception(__('basemodule::app.delete-failed'));
        }

        return (bool) $deleted;
    }

    /**
     * When a role grants all permissions, the stored permissions list must be
     * cleared (the hasPermission() check short-circuits on permission_type=all).
     */
    private function normalizePermissions(array $data): array
    {
        if (($data['permission_type'] ?? null) === 'all') {
            $data['permissions'] = null;
        }

        return $data;
    }
}
