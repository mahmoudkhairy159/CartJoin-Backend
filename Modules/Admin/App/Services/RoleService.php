<?php

declare(strict_types=1);

namespace Modules\Admin\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Admin\App\Contracts\RoleServiceInterface;
use Modules\Admin\App\Exceptions\CannotDeleteSuperAdminRoleException;
use Modules\Admin\App\Exceptions\RoleInUseException;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Admin\App\Repositories\RoleRepository;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;

class RoleService extends BaseService implements RoleServiceInterface
{
    public function __construct(
        private readonly RoleRepository $roleRepository,
        private readonly AdminPrivilegePolicy $privilegePolicy,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->roleRepository;
    }

    private function actor(): ?Admin
    {
        $user = Auth::guard('admin-api')->user();

        return $user instanceof Admin ? $user : null;
    }

    private function normalizePermissions(array $data): array
    {
        if (($data['permission_type'] ?? null) === 'all') {
            $data['permissions'] = null;
        }

        return $data;
    }

    private function assertGrantCeiling(array $data): void
    {
        $this->privilegePolicy->assertCanGrantRolePayload(
            $this->actor(),
            (string) ($data['permission_type'] ?? 'custom'),
            $data['permissions'] ?? null,
        );
    }

    public function getAllWithoutPagination(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = []): Collection
    {
        return $this->roleRepository->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)->get();
    }

    /** @throws Exception */
    public function createOne(array $data): Role
    {
        $this->assertGrantCeiling($data);
        $data = $this->normalizePermissions($data);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($data): Role {
            $record = $this->roleRepository->createOne($data);

            if (! $record) {
                throw new Exception(__('basemodule::app.create-failed'));
            }


            app(AuditLogServiceInterface::class)->recordTransactional(null, 'platform-role.created', $record, [
                'attributes' => $record->only(['name', 'permission_type', 'permissions']),
            ], $this->actor());

            return $record;
        });
    }

    /** @throws Exception */
    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): Role
    {
        $role = $this->roleRepository->getOneById($id, $with, $selected, $withCount);

        if (! $role) {
            throw new Exception(__('basemodule::app.not-found'), 404);
        }

        return $role;
    }

    /** @throws Exception */
    public function updateOne(array $data, int $id): bool
    {
        $role = $this->findOneById($id);
        $this->assertGrantCeiling($data);

        $data = $this->normalizePermissions($data);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($data, $id, $role): bool {
            $updated = $this->roleRepository->updateOne($data, $id);

            if (! $updated) {
                throw new Exception(__('basemodule::app.update-failed'));
            }


            $auditedFields = ['name', 'permission_type', 'permissions'];
            app(AuditLogServiceInterface::class)->recordTransactional(null, 'platform-role.updated', $role, [
                'old' => $role->only($auditedFields),
                'attributes' => $role->fresh()?->only($auditedFields),
            ], $this->actor());

            return (bool) $updated;
        });
    }

    /** @throws Exception */
    public function deleteOne(int $id): bool
    {
        // REQ-025-007: super-admin delete protection relocated here from
        // RoleController (was an inline `if ($id == 1)` there). The rejection
        // message/status is unchanged — the Service throws a typed exception
        // and the Controller maps it back to the same envelope (400 +
        // localized message) by catching the exception's type, not a magic
        // numeric code shared with other Exceptions.
        if ($id === Role::SUPER_ADMIN_ID) {
            throw new CannotDeleteSuperAdminRoleException(__('admin::app.roles.cannot-delete-super-admin'));
        }

        // DATA-001: service-level defence against orphaning administrators.
        // Deleting an in-use role used to leave dangling `role_id` values on
        // assigned admins, who then silently lost every permission (because
        // `Admin::hasPermission()` returns false when the `role` relation
        // resolves to null). The role is loaded via the not-found-aware
        // `findOneById()` (which throws the 404-mapped Exception for a missing
        // id) before counting its assignments, so the ordering is:
        // (1) super-admin id 1 → 400; (2) not found → 404; (3) in-use → 400
        // with count; (4) delete succeeds. The `admins.role_id` FK's
        // restrictOnDelete() is an independent schema-level barrier behind
        // this check.
        $role = $this->findOneById($id);

        $assignedCount = $role->admins()->count();

        if ($assignedCount > 0) {
            throw new RoleInUseException(__('admin::app.roles.cannot-delete-in-use', ['count' => $assignedCount]));
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($id, $role): bool {
            $deleted = $this->roleRepository->deleteOne($id);

            if (! $deleted) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }


            app(AuditLogServiceInterface::class)->recordTransactional(null, 'platform-role.deleted', $role, [
                'old' => $role->only(['name', 'permission_type', 'permissions']),
            ], $this->actor());

            return (bool) $deleted;
        });
    }
}
