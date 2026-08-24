<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Casts\VendorRolePermissionTypeCast;
use Modules\VendorAdmin\App\Enums\VendorRolePermissionType;
use Modules\VendorAdmin\App\Filters\VendorRoleFilter;

class VendorRole extends Model implements TranslatableContract
{
    use Filterable,
        HasFactory,
        Translatable;

    /**
     * Grant-type shorthands for seeders and tests. Derived from
     * {@see VendorRolePermissionType} rather than re-declared, so the enum
     * stays the single source of truth for the int backing.
     */
    public const PERMISSION_TYPE_ALL = VendorRolePermissionType::ALL->value;

    public const PERMISSION_TYPE_CUSTOM = VendorRolePermissionType::CUSTOM->value;

    protected $table = 'vendor_roles';

    /**
     * Translatable attributes (mirrors TenantRole).
     */
    public $translatedAttributes = [
        'name',
        'description',
    ];

    protected $fillable = [
        'vendor_id',
        'permission_type',
        'permissions',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'permissions' => 'array',
        'permission_type' => VendorRolePermissionTypeCast::class,
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(VendorRoleFilter::class);
    }

    /**
     * The vendor (global organization) that owns this role definition.
     *
     * Added by `specs/031-vendor-admin-audit` (REQ-031-002): `vendor_roles` is
     * now vendor-scoped, so each role belongs to exactly one vendor and the
     * vendor portal only ever lists/selects the acting vendor's own roles.
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function vendorAdmins(): HasMany
    {
        return $this->hasMany(VendorAdmin::class, 'role_id');
    }
}
