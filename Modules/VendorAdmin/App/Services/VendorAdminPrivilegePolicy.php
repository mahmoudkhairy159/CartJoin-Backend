<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\DB;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\Vendor;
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
 * check. The grant ceiling applies to vendor users. Every surface must
 * preserve the vendor's last usable owner.
 */
final class VendorAdminPrivilegePolicy
{
    public function lockVendors(int ...$vendorIds): void
    {
        Vendor::query()->whereKey(array_unique($vendorIds))->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function currentActor(int $actorId, int $vendorId, string $permission, ?int $tenantId = null): VendorAdmin
    {
        $tenantId ??= app(TenantContextInterface::class)->id();
        if ($tenantId !== null && DB::transactionLevel() > 0) {
            $link = DB::table('tenant_vendors')->where('vendor_id', $vendorId)->where('tenant_id', $tenantId)
                ->lockForUpdate()->first(['status']);
            if ((int) ($link->status ?? 0) !== TenantVendorStatus::APPROVED->value) {
                throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.privilege-actor-required'));
            }
        }

        $actor = VendorAdmin::query()->with('role')->where('vendor_id', $vendorId)->find($actorId);
        if (! $actor || ! $actor->is_active || $actor->blocked || ! $actor->hasPermission($permission)
            || ! Vendor::query()->whereKey($vendorId)->where('is_active', 1)->exists()) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.privilege-actor-required'));
        }

        if ($tenantId !== null && ! $this->hasApprovedWorkspace($vendorId, $tenantId)) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.privilege-actor-required'));
        }

        return $actor;
    }

    public function hasApprovedWorkspace(int $vendorId, ?int $tenantId = null): bool
    {
        return DB::table('tenant_vendors')->join('vendors', 'vendors.id', '=', 'tenant_vendors.vendor_id')
            ->join('tenants', 'tenants.id', '=', 'tenant_vendors.tenant_id')
            ->where('tenant_vendors.vendor_id', $vendorId)
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_vendors.tenant_id', $tenantId))
            ->where('tenant_vendors.status', TenantVendorStatus::APPROVED->value)
            ->where('tenants.is_active', 1)->whereNull('tenants.archived_at')
            ->where('vendors.is_active', 1)->exists();
    }

    public function lockWorkspace(int $vendorId, int $tenantId): void
    {
        DB::table('tenant_vendors')->where('vendor_id', $vendorId)->where('tenant_id', $tenantId)
            ->lockForUpdate()->first(['id']);
    }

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

        if (! empty($data['is_owner']) && ! $actor->is_owner) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-change-owner-status'));
        }

        if (! empty($data['role_id'])) {
            $role = VendorRole::query()->where('vendor_id', $actor->vendor_id)->find((int) $data['role_id']);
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

        if ($this->isFullyPrivileged($target)) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-mutate-more-privileged-staff'));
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

        if ($changingRole && $data['role_id'] !== null) {
            $role = VendorRole::query()->find((int) $data['role_id']);
            if ($role === null || (int) $role->vendor_id !== (int) $target->vendor_id) {
                throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-assign-privileged-role'));
            }
            $this->assertCanAssignRole($actor, $role);
        }
    }

    public function assertCanDeleteStaff(?VendorAdmin $actor, VendorAdmin $target): void
    {
        $this->assertCanMutateStaff($actor, $target);
        $this->assertNotSelf($actor, $target);
    }

    public function assertRetainsOwner(VendorAdmin $target, array $changes, ?int $excludedRoleId = null): void
    {
        if (! $target->is_owner || ! $target->is_active || $target->blocked) {
            return;
        }

        $vendorId = (int) $target->vendor_id;
        $roleId = array_key_exists('role_id', $changes) ? $changes['role_id'] : $target->role_id;
        $stillOwner = (int) ($changes['vendor_id'] ?? $vendorId) === $vendorId
            && (bool) ($changes['is_owner'] ?? $target->is_owner)
            && (bool) ($changes['is_active'] ?? $target->is_active)
            && ! (bool) ($changes['blocked'] ?? $target->blocked)
            && empty($changes['deleted_by_user_at']);
        $roleChanged = (int) $roleId !== (int) $target->role_id;
        if ($stillOwner && (! $roleChanged || $this->ownerRoleIsUsable($vendorId, (int) $roleId))) {
            return;
        }

        if (! $this->hasUsableOwner($vendorId, (int) $target->id, $excludedRoleId)) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-remove-last-owner'));
        }
    }

    public function hasUsableOwner(int $vendorId, ?int $excludedStaffId = null, ?int $excludedRoleId = null): bool
    {
        return VendorAdmin::query()
            ->with(['role' => fn ($query) => $query->when(DB::transactionLevel() > 0, fn ($role) => $role->lockForUpdate())])
            ->where('vendor_id', $vendorId)
            ->when($excludedStaffId !== null, fn ($query) => $query->where('id', '!=', $excludedStaffId))
            ->where('is_owner', 1)
            ->where('is_active', 1)
            ->where('blocked', 0)
            ->when($excludedRoleId !== null, fn ($query) => $query->where('role_id', '!=', $excludedRoleId))
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())
            ->get()
            ->contains(fn (VendorAdmin $owner): bool => $owner->role !== null
                && (int) $owner->role->vendor_id === $vendorId
                && $this->roleCanManageStaff($owner->role));
    }

    public function ownerRoleIsUsable(int $vendorId, int $roleId): bool
    {
        $role = VendorRole::query()->where('vendor_id', $vendorId)
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())
            ->find($roleId);

        return $role !== null && $this->roleCanManageStaff($role);
    }

    private function roleCanManageStaff(VendorRole $role): bool
    {
        return $this->grantsStaffManagement($role->permission_type, $role->permissions ?? []);
    }

    public function grantsStaffManagement(VendorRolePermissionType $type, array $permissions): bool
    {
        return $type === VendorRolePermissionType::ALL || array_diff(
            ['vendor-staff.show', 'vendor-staff.create', 'vendor-staff.update', 'vendor-roles.show'],
            $permissions,
        ) === [];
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
