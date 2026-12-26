<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Admin\App\Models\Admin;
use Modules\TenantAdmin\App\Contracts\TenantAdminRepositoryInterface;
use Modules\TenantAdmin\App\Exceptions\TenantRolePrivilegeDeniedException;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;

final readonly class TenantStaffPolicy
{
    public function __construct(private TenantRolePrivilegePolicy $roles, private TenantAdminRepositoryInterface $staff) {}

    public function lockTenants(int ...$tenantIds): void
    {
        DB::table('tenants')->whereIn('id', $tenantIds)->orderBy('id')->lockForUpdate()->get();
    }

    public function actor(int $tenantId, int $actorId, string $permission): TenantAdmin
    {
        $actor = TenantAdmin::query()->where('tenant_id', $tenantId)->eligible()->where('branch_access_restricted', 0)
            ->with(['role' => fn ($query) => $query->lockForUpdate()])->lockForUpdate()->find($actorId);
        if ($actor === null || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }

        return $actor;
    }

    public function platformActor(int $actorId, string $permission): Admin
    {
        $actor = Admin::query()->where('is_active', 1)->where('blocked', 0)->with('role')->find($actorId);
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

        $role = TenantRole::query()->where('tenant_id', $tenantId)->findOrFail($roleId);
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

            if ($this->staff->identityMatches($value, $tenantId)
                ->when($admin !== null, fn ($query) => $query->where('id', '!=', $admin->id))->exists()) {
                throw ValidationException::withMessages([$field => __('tenantadmin::app.staff.identity-exists')]);
            }
        }
    }

    public function assertOwnerCanLeave(TenantAdmin $admin): void
    {
        if (! $admin->is_owner || ! $admin->canAccessWorkspace()) {
            return;
        }

        $anotherOwner = TenantAdmin::query()->where('tenant_id', $admin->tenant_id)->eligible()->where('branch_access_restricted', 0)
            ->where('is_owner', 1)->where('id', '!=', $admin->id)->lockForUpdate()->first();

        if ($anotherOwner === null) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'statusCode' => 409,
                'message' => __('tenantadmin::app.staff.last-owner'),
                'errors' => [],
            ], 409));
        }
    }
}
