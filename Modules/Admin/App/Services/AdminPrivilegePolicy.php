<?php

declare(strict_types=1);

namespace Modules\Admin\App\Services;

use Modules\Admin\App\Enums\RolePermissionType;
use Modules\Admin\App\Exceptions\AdminPrivilegeDeniedException;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;

/**
 * Service-level privileged-identity / grant-ceiling policy (SEC-002).
 *
 * Middleware only checks action keys; this policy compares actor rank, target
 * sensitivity, requested role, and last-viable fully-privileged admin invariants.
 */
final class AdminPrivilegePolicy
{
    public function assertCanAssignRole(?Admin $actor, Role $role): void
    {
        $this->requireActor($actor);

        if ($this->isFullyPrivileged($actor)) {
            return;
        }

        if ($this->roleIsFullyPrivileged($role)) {
            throw new AdminPrivilegeDeniedException(__('admin::app.admins.cannot-assign-privileged-role'));
        }

        $actorPermissions = $this->permissionKeys($actor);
        $rolePermissions = array_values(array_unique($role->permissions ?? []));

        foreach ($rolePermissions as $permission) {
            if (! in_array($permission, $actorPermissions, true)) {
                throw new AdminPrivilegeDeniedException(__('admin::app.admins.cannot-assign-role-beyond-grant'));
            }
        }
    }

    public function assertCanGrantRolePayload(?Admin $actor, string $permissionType, ?array $permissions): void
    {
        $this->requireActor($actor);

        if ($this->isFullyPrivileged($actor)) {
            return;
        }

        if ($permissionType === RolePermissionType::ALL->label()) {
            throw new AdminPrivilegeDeniedException(__('admin::app.roles.cannot-grant-all-permission-type'));
        }

        foreach (array_values(array_unique($permissions ?? [])) as $permission) {
            if (! is_string($permission) || ! in_array($permission, $this->permissionKeys($actor), true)) {
                throw new AdminPrivilegeDeniedException(__('admin::app.roles.cannot-grant-permissions-beyond-grant'));
            }
        }
    }

    public function assertCanMutateAdmin(?Admin $actor, Admin $target): void
    {
        $this->requireActor($actor);
        $target->loadMissing('role');

        if ($this->isFullyPrivileged($actor)) {
            return;
        }

        if ($this->isFullyPrivileged($target)) {
            throw new AdminPrivilegeDeniedException(__('admin::app.admins.cannot-mutate-privileged-admin'));
        }

        if ($target->role === null) {
            return;
        }

        foreach ($this->permissionKeys($target) as $permission) {
            if (! in_array($permission, $this->permissionKeys($actor), true)) {
                throw new AdminPrivilegeDeniedException(__('admin::app.admins.cannot-mutate-more-privileged-admin'));
            }
        }
    }

    public function assertCanChangeStatus(?Admin $actor, Admin $target): void
    {
        $this->assertCanMutateAdmin($actor, $target);
        $this->assertNotSelf($actor, $target, 'status');
        $this->assertNotLastActivePrivilegedAdmin($target);
    }

    public function assertCanDeleteAdmin(?Admin $actor, Admin $target): void
    {
        $this->assertCanMutateAdmin($actor, $target);
        $this->assertNotSelf($actor, $target, 'delete');
        $this->assertNotLastActivePrivilegedAdmin($target);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assertCanUpdateAdmin(?Admin $actor, Admin $target, array $data): void
    {
        $this->assertCanMutateAdmin($actor, $target);

        $changingRole = array_key_exists('role_id', $data) && (int) $data['role_id'] !== (int) $target->role_id;
        $changingActive = array_key_exists('is_active', $data) && (int) $data['is_active'] !== (int) $target->is_active;
        $changingBlocked = array_key_exists('blocked', $data) && (int) $data['blocked'] !== (int) $target->blocked;
        $changingPassword = array_key_exists('password', $data) && filled($data['password']);

        if ($actor !== null && (int) $actor->id === (int) $target->id) {
            if ($changingRole || $changingActive || $changingBlocked) {
                throw new AdminPrivilegeDeniedException(__('admin::app.admins.cannot-change-own-security-fields'));
            }
        }

        if ($changingRole) {
            $role = Role::query()->find((int) $data['role_id']);
            if ($role === null) {
                throw new AdminPrivilegeDeniedException(__('admin::app.admins.cannot-assign-privileged-role'));
            }
            $this->assertCanAssignRole($actor, $role);

            if ($this->isFullyPrivileged($target) && ! $this->roleIsFullyPrivileged($role)) {
                $this->assertNotLastActivePrivilegedAdmin($target);
            }
        }

        if (($changingActive && (int) ($data['is_active'] ?? 1) === 0)
            || ($changingBlocked && (int) ($data['blocked'] ?? 0) === 1)) {
            $this->assertNotSelf($actor, $target, 'status');
            $this->assertNotLastActivePrivilegedAdmin($target);
        }

        if ($changingPassword && $actor !== null && (int) $actor->id !== (int) $target->id) {
            $this->assertCanMutateAdmin($actor, $target);
        }
    }

    public function assertNotLastActivePrivilegedAdmin(Admin $target): void
    {
        $target->loadMissing('role');

        if (! $this->isFullyPrivileged($target)) {
            return;
        }

        if ((int) $target->is_active !== 1 || (int) $target->blocked === 1) {
            return;
        }

        $remaining = Admin::query()
            ->where('id', '!=', $target->id)
            ->where('is_active', 1)
            ->where(function ($query): void {
                $query->where('blocked', 0)->orWhereNull('blocked');
            })
            ->whereHas('role', function ($query): void {
                $query->where('permission_type', RolePermissionType::ALL->value);
            })
            ->count();

        if ($remaining === 0) {
            throw new AdminPrivilegeDeniedException(__('admin::app.admins.cannot-disable-last-privileged-admin'));
        }
    }

    private function requireActor(?Admin $actor): void
    {
        if ($actor === null) {
            throw new AdminPrivilegeDeniedException(__('admin::app.admins.privilege-actor-required'));
        }
    }

    private function assertNotSelf(?Admin $actor, Admin $target, string $action): void
    {
        if ($actor !== null && (int) $actor->id === (int) $target->id) {
            $message = match ($action) {
                'delete' => __('admin::app.admins.cannot-delete-self'),
                default => __('admin::app.admins.cannot-change-own-status'),
            };

            throw new AdminPrivilegeDeniedException($message);
        }
    }

    private function isFullyPrivileged(Admin $admin): bool
    {
        $admin->loadMissing('role');

        return $admin->role !== null && $this->roleIsFullyPrivileged($admin->role);
    }

    private function roleIsFullyPrivileged(Role $role): bool
    {
        return $role->permission_type === RolePermissionType::ALL;
    }

    /**
     * @return list<string>
     */
    private function permissionKeys(Admin $admin): array
    {
        $admin->loadMissing('role');

        if ($admin->role === null) {
            return [];
        }

        if ($this->roleIsFullyPrivileged($admin->role)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            $admin->role->permissions ?? [],
            static fn ($permission): bool => is_string($permission) && $permission !== ''
        )));
    }
}
