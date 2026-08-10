<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\TenantAdmin\App\Contracts\TenantRoleServiceInterface;
use Modules\TenantAdmin\App\Enums\TenantRolePermissionType;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\TenantAdmin\App\Repositories\TenantRoleRepository;

class TenantRoleService extends BaseService implements TenantRoleServiceInterface
{
    public function __construct(
        private readonly TenantRoleRepository $tenantRoleRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->tenantRoleRepository;
    }

    public function getAllWithoutPagination(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Collection {
        return $this->tenantRoleRepository
            ->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->get();
    }

    /** @throws Exception */
    public function createOne(array $data): TenantRole
    {
        $data = $this->normalizePermissions($data);

        $record = $this->tenantRoleRepository->createOne($data);

        if (! $record) {
            throw new Exception(__('basemodule::app.create-failed'));
        }

        return $record;
    }

    /** @throws Exception */
    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): TenantRole
    {
        $role = $this->tenantRoleRepository->getOneById($id, $with, $selected, $withCount);

        if (! $role) {
            throw new Exception(__('basemodule::app.not-found'), 404);
        }

        return $role;
    }

    /** @throws Exception */
    public function updateOne(array $data, int $id): bool
    {
        $this->findOneById($id);

        $data = $this->normalizePermissions($data);

        $updated = $this->tenantRoleRepository->updateOne($data, $id);

        if (! $updated) {
            throw new Exception(__('basemodule::app.update-failed'));
        }

        return (bool) $updated;
    }

    /** @throws Exception */
    public function deleteOne(int $id): bool
    {
        $this->findOneById($id);

        $deleted = $this->tenantRoleRepository->deleteOne($id);

        if (! $deleted) {
            throw new Exception(__('basemodule::app.delete-failed'));
        }

        return (bool) $deleted;
    }

    private function normalizePermissions(array $data): array
    {
        if (($data['permission_type'] ?? null) === 'all') {
            $data['permissions'] = null;
        }

        return $data;
    }
}
