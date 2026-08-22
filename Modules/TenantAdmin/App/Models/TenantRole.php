<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Casts\TenantRolePermissionTypeCast;
use Modules\TenantAdmin\App\Enums\TenantRolePermissionType;
use Modules\TenantAdmin\App\Filters\TenantRoleFilter;

class TenantRole extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory,
        Translatable;

    /**
     * Grant-type shorthands for seeders and tests. Derived from
     * {@see TenantRolePermissionType} rather than re-declared, so the enum
     * stays the single source of truth for the int backing.
     */
    public const PERMISSION_TYPE_ALL = TenantRolePermissionType::ALL->value;

    public const PERMISSION_TYPE_CUSTOM = TenantRolePermissionType::CUSTOM->value;

    protected $table = 'tenant_roles';

    public function modelFilter()
    {
        return $this->provideFilter(TenantRoleFilter::class);
    }

    /**
     * Translatable attributes.
     */
    public $translatedAttributes = [
        'name',
        'description',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'tenant_id',
        'permission_type',
        'permissions',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'permissions' => 'array',
        'permission_type' => TenantRolePermissionTypeCast::class,
    ];

    /**
     * The tenant that owns this role (Constitution Principle I: roles are
     * tenant-scoped, not a global catalog, since the 028 audit).
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Get the admins.
     */
    public function tenantAdmins()
    {
        return $this->hasMany(TenantAdmin::class, 'role_id');
    }

    /**
     * The accessors to append to the model's array form.
     *
     * @var array
     */
    protected $appends = [
        'all_permissions_with_active_status',
    ];

    /**
     * Get all permissions with their active status maintaining the original structure.
     * Returns the complete ACL structure with an 'active' flag for each permission.
     *
     * @return array
     */
    public function getAllPermissionsWithActiveStatusAttribute()
    {
        // Get all tenant permissions from config
        $allPermissions = core()->getTenantACL() ?? [];
        $modelPermissions = is_array($this->permissions) ? $this->permissions : [];
        $result = [];

        // If permission_type is 'all', mark all permissions as active
        if ($this->permission_type === TenantRolePermissionType::ALL) {
            foreach ($allPermissions as $moduleKey => $module) {
                $result[$moduleKey] = [
                    'name' => $module['name'],
                    'sort' => $module['sort'],
                    'permissions' => [],
                ];

                foreach ($module['permissions'] as $permission) {
                    $permissionKey = $permission['key'];
                    $result[$moduleKey]['permissions'][] = [
                        'key' => $permissionKey,
                        'name' => $permission['name'],
                        'active' => true,
                    ];
                }
            }

            return $result;
        }

        // Otherwise, use the original logic
        foreach ($allPermissions as $moduleKey => $module) {
            $result[$moduleKey] = [
                'name' => $module['name'],
                'sort' => $module['sort'],
                'permissions' => [],
            ];

            foreach ($module['permissions'] as $permission) {
                $permissionKey = $permission['key'];
                $result[$moduleKey]['permissions'][] = [
                    'key' => $permissionKey,
                    'name' => $permission['name'],
                    'active' => $this->isPermissionActive($permissionKey, $modelPermissions),
                ];
            }
        }

        return $result;
    }

    /**
     * Check if a specific permission is active/granted for the current model.
     * Supports both string and array-based permission formats.
     *
     * @param  string  $permissionKey  The permission key to check
     * @param  array  $modelPermissions  Array of permissions assigned to the model
     * @return bool True if permission is active, false otherwise
     */
    private function isPermissionActive(string $permissionKey, array $modelPermissions): bool
    {
        // Direct string match
        if (in_array($permissionKey, $modelPermissions)) {
            return true;
        }

        // Check if model permissions contain objects/arrays with the permission key
        foreach ($modelPermissions as $modelPermission) {
            if (is_array($modelPermission)) {
                // If it's an associative array with 'key' field
                if (isset($modelPermission['key']) && $modelPermission['key'] === $permissionKey) {
                    return true;
                }
                // If model permission is an array, check if it contains our key
                if (in_array($permissionKey, $modelPermission)) {
                    return true;
                }
            }
        }

        return false;
    }
}
