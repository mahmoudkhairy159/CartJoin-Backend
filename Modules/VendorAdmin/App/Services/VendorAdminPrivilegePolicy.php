<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Services;

use Modules\VendorAdmin\App\Enums\VendorRolePermissionType;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;

/**
 * Vendor-portal staff-record privilege-escalation policy (SEC-001).
 *
 * `vendorPermission:vendor-staff.create/update` only proves the actor may
 * touch the staff CRUD endpoints; it says nothing about which role,
 * permissions, or owner state they may hand out. This policy adds the
 * missing grant ceiling and owner protection on top of that middleware
 * check. It is applied only on the vendor-portal surface — the Platform
 * Admin surface is an explicitly authorized, already fully-privileged
 * actor and is not subject to it.
 */
final class VendorAdminPrivilegePolicy
{
    /**
     * A delegated staff manager may only assign a role whose permissions are
     * a subset of their own, and may never hand out an all-permissions role
     * unless they hold one themselves (or are the vendor owner).
     */
    public function assertCanAssignRole(?VendorAdmin $actor, VendorRole $role): void
    {
        $this->requireActor($actor);

        if ($actor->is_owner) {
            return;
        }

        if ($this->isFullyPrivileged($actor)) {
            return;
        }

        if ($this->roleIsFullyPrivileged($role)) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-assign-privileged-role'));
        }

        $actorPermissions = $this->permissionKeys($actor);
        $rolePermissions = array_values(array_unique($role->permissions ?? []));

        foreach ($rolePermissions as $permission) {
            if (! in_array($permission, $actorPermissions, true)) {
                throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-assign-role-beyond-grant'));
            }
        }
    }

    /**
     * Grant-ceiling check for creating/updating a vendor-owned role
     * definition directly (GAP-002): an actor cannot author a role that
     * grants a permission they do not themselves hold.
     */
    public function assertCanGrantRolePayload(?VendorAdmin $actor, VendorRolePermissionType $permissionType, ?array $permissions): void
    {
        $this->requireActor($actor);

        if ($actor->is_owner || $this->isFullyPrivileged($actor)) {
            return;
        }

        if ($permissionType === VendorRolePermissionType::ALL) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_roles.cannot-grant-all-permission-type'));
        }

        foreach (array_values(array_unique($permissions ?? [])) as $permission) {
            if (! is_string($permission) || ! in_array($permission, $this->permissionKeys($actor), true)) {
                throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_roles.cannot-grant-permissions-beyond-grant'));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assertCanCreateStaff(?VendorAdmin $actor, array $data): void
    {
        $this->requireActor($actor);

        if ($actor->is_owner || $this->isFullyPrivileged($actor)) {
            return;
        }

        if (! empty($data['is_owner'])) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-change-owner-status'));
        }

        if (! empty($data['role_id'])) {
            $role = VendorRole::query()->find((int) $data['role_id']);
            if ($role === null) {
                throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-assign-privileged-role'));
            }
            $this->assertCanAssignRole($actor, $role);
        }
    }

    public function assertCanMutateStaff(?VendorAdmin $actor, VendorAdmin $target): void
    {
        $this->requireActor($actor);
        $target->loadMissing('role');

        if ($actor->is_owner) {
            return;
        }

        if ($target->is_owner) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-mutate-owner'));
        }

        if ($this->isFullyPrivileged($actor)) {
            return;
        }

        if ($target->role === null) {
            return;
        }

        foreach ($this->permissionKeys($target) as $permission) {
            if (! in_array($permission, $this->permissionKeys($actor), true)) {
                throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-mutate-more-privileged-staff'));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assertCanUpdateStaff(?VendorAdmin $actor, VendorAdmin $target, array $data): void
    {
        $this->assertCanMutateStaff($actor, $target);

        $changingRole = array_key_exists('role_id', $data) && (int) $data['role_id'] !== (int) $target->role_id;
        $changingOwner = array_key_exists('is_owner', $data) && (int) $data['is_owner'] !== (int) $target->is_owner;
        $changingActive = array_key_exists('is_active', $data) && (int) $data['is_active'] !== (int) $target->is_active;

        // Self-promotion / self-mutation of security-sensitive fields.
        if ($this->isSelf($actor, $target)) {
            if ($changingRole || $changingOwner || $changingActive) {
                throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-change-own-security-fields'));
            }
        }

        // Only an existing owner can grant or revoke owner status.
        if ($changingOwner && ! $actor->is_owner) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-change-owner-status'));
        }

        if ($changingRole) {
            $role = VendorRole::query()->find((int) $data['role_id']);
            if ($role === null || (int) $role->vendor_id !== (int) $target->vendor_id) {
                throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-assign-privileged-role'));
            }
            $this->assertCanAssignRole($actor, $role);
        }

        $deactivatingOwner = $changingActive && (int) ($data['is_active'] ?? 1) === 0 && $target->is_owner;
        $revokingOwner = $changingOwner && (int) ($data['is_owner'] ?? 1) === 0;

        if ($deactivatingOwner || $revokingOwner) {
            $this->assertNotSelf($actor, $target);
            $this->assertNotLastActiveOwner($target);
        }

    }

    public function assertCanChangeStatus(?VendorAdmin $actor, VendorAdmin $target): void
    {
        $this->assertCanMutateStaff($actor, $target);
        $this->assertNotSelf($actor, $target);

        if ($target->is_owner) {
            $this->assertNotLastActiveOwner($target);
        }
    }

    public function assertCanDeleteStaff(?VendorAdmin $actor, VendorAdmin $target): void
    {
        $this->assertCanMutateStaff($actor, $target);
        $this->assertNotSelf($actor, $target);

        if ($target->is_owner) {
            $this->assertNotLastActiveOwner($target);
        }
    }

    /**
     * The last active owner of a vendor can never be demoted, deactivated,
     * or removed — that vendor would otherwise be left without anyone able
     * to administer it.
     */
    public function assertNotLastActiveOwner(VendorAdmin $target): void
    {
        if (! $target->is_owner) {
            return;
        }

        $remaining = VendorAdmin::query()
            ->where('vendor_id', $target->vendor_id)
            ->where('id', '!=', $target->id)
            ->where('is_owner', 1)
            ->where('is_active', 1)
            ->count();

        if ($remaining === 0) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-remove-last-owner'));
        }
    }

    private function requireActor(?VendorAdmin $actor): void
    {
        if ($actor === null) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.privilege-actor-required'));
        }
    }

    private function isSelf(?VendorAdmin $actor, VendorAdmin $target): bool
    {
        return $actor !== null && (int) $actor->id === (int) $target->id;
    }

    private function assertNotSelf(?VendorAdmin $actor, VendorAdmin $target): void
    {
        if ($this->isSelf($actor, $target)) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-change-own-status'));
        }
    }

    private function isFullyPrivileged(VendorAdmin $admin): bool
    {
        $admin->loadMissing('role');

        return $admin->role !== null && $this->roleIsFullyPrivileged($admin->role);
    }

    private function roleIsFullyPrivileged(VendorRole $role): bool
    {
        return $role->permission_type === VendorRolePermissionType::ALL;
    }

    /**
     * @return list<string>
     */
    private function permissionKeys(VendorAdmin $admin): array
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
