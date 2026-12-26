<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;
use Modules\Admin\App\Models\Admin;
use Modules\TenantAdmin\App\Contracts\TenantAdminRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantRoleRepositoryInterface;
use Modules\TenantAdmin\App\Exceptions\TenantRolePrivilegeDeniedException;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class TenantStaffPolicy
{
    public function __construct(
        private TenantRolePrivilegePolicy $roles,
        private TenantAdminRepositoryInterface $staff,
        private TenantRoleRepositoryInterface $roleRecords,
    ) {}

    public function lockTenants(int ...$tenantIds): void
    {
        $this->staff->lockTenants(...$tenantIds);
    }

    public function actor(int $tenantId, int $actorId, string $permission): TenantAdmin
    {
        $actor = $this->staff->lockWorkspaceAdmin($tenantId, $actorId);
        if ($actor === null || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }

        return $actor;
    }

    public function platformActor(int $actorId, string $permission): Admin
    {
        $actor = $this->staff->activePlatformAdmin($actorId);
        if ($actor === null || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }

        return $actor;
    }

    public function assertCanAssign(?TenantAdmin $actor, int $tenantId, ?int $roleId): void
    {
        if ($roleId === null) {
            return;
        }

        $role = $this->roleRecords->lockForTenant($tenantId, $roleId);
        try {
            $this->roles->assertCanGrantRolePayload($actor, $role->permission_type->label(), $role->permissions);
        } catch (TenantRolePrivilegeDeniedException $e) {
            throw new AuthorizationException($e->getMessage(), previous: $e);
        }
    }

    public function assertCanManage(?TenantAdmin $actor, TenantAdmin $target): void
    {
        if ($actor === null) {
            return;
        }

        if ($target->is_owner && ! $actor->is_owner) {
            throw new AuthorizationException;
        }

        $this->assertCanAssign($actor, (int) $target->tenant_id, $target->role_id);
    }

    public function assertIdentityChanges(int $tenantId, array $data, ?TenantAdmin $admin = null): void
    {
        foreach (['username', 'email', 'phone'] as $field) {
            $value = $data[$field] ?? null;
            if (! is_string($value) || $value === '' || $value === $admin?->getAttribute($field)) {
                continue;
            }

            if ($this->staff->identityInUse($value, $tenantId, $admin?->id)) {
                throw ValidationException::withMessages([$field => __('tenantadmin::app.staff.identity-exists')]);
            }
        }
    }

    public function assertOwnerCanLeave(TenantAdmin $admin): void
    {
        if (! $admin->is_owner || ! $admin->canAccessWorkspace()) {
            return;
        }

        if (! $this->staff->hasAnotherOwner($admin)) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'statusCode' => 409,
                'message' => __('tenantadmin::app.staff.last-owner'),
                'errors' => [],
            ], 409));
        }
    }
}
