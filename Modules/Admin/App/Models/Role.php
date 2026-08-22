<?php

declare(strict_types=1);

namespace Modules\Admin\App\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Admin\App\Casts\RolePermissionTypeCast;
use Modules\Admin\App\Enums\RolePermissionType;
use Modules\Admin\App\Filters\RolesFilter;
use Modules\Core\App\Traits\TracksUserActionsTrait;

class Role extends Model implements TranslatableContract
{
    use Filterable;
    use HasFactory;
    use TracksUserActionsTrait;
    use Translatable;

    /**
     * The attributes that are translatable.
     *
     * @var array<int, string>
     */
    public $translatedAttributes = [
        'name',
        'description',
    ];

    /**
     * The super-admin role id (the seeded platform-wide super role).
     *
     * Centralized here as a named constant (REQ-025-007) so the delete guard
     * lives in RoleService rather than as a magic literal `1` in the
     * Controller — matching the module's existing Service-override pattern.
     */
    public const SUPER_ADMIN_ID = 1;

    /**
     * Grant-type shorthands for seeders and tests. Derived from
     * {@see RolePermissionType} rather than re-declared, so the enum stays the
     * single source of truth for the int backing (1 = ALL, 2 = CUSTOM).
     */
    public const PERMISSION_TYPE_ALL = RolePermissionType::ALL->value;

    public const PERMISSION_TYPE_CUSTOM = RolePermissionType::CUSTOM->value;

    public function modelFilter()
    {
        return $this->provideFilter(RolesFilter::class);
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'permission_type',
        'permissions',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'permissions' => 'array',
        'permission_type' => RolePermissionTypeCast::class,
    ];

    /**
     * Get the admins.
     */
    public function admins()
    {
        return $this->hasMany(Admin::class);
    }
}
