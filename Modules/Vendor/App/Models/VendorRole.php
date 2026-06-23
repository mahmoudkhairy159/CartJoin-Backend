<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Vendor\App\Filters\VendorRoleFilter;
use Modules\VendorAdmin\App\Models\VendorAdmin;

class VendorRole extends Model
{
    use Filterable,
        HasFactory;

    public const PERMISSION_TYPE_ALL = 'all';

    public const PERMISSION_TYPE_CUSTOM = 'custom';

    protected $table = 'vendor_roles';

    protected $fillable = [
        'permission_type',
        'permissions',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'permissions' => 'array',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(VendorRoleFilter::class);
    }

    public function vendorAdmins(): HasMany
    {
        return $this->hasMany(VendorAdmin::class, 'role_id');
    }
}
