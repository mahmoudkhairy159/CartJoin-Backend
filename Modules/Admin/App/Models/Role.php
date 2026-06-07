<?php

namespace Modules\Admin\App\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Admin\App\Filters\RolesFilter;

class Role extends Model implements TranslatableContract
{
    use Filterable;
    use HasFactory;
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

    const PERMISSION_TYPE_ALL = 'all';

    const PERMISSION_TYPE_CUSTOM = 'custom';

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
        'can_control_any_contract',
        'created_by',
        'updated_by',
    ];

    protected $attributes = [
        'can_control_any_contract' => 0,
    ];

    protected $casts = [
        'permissions' => 'array',
        'can_control_any_contract' => 'integer',
    ];

    /**
     * Get the admins.
     */
    public function admins()
    {
        return $this->hasMany(Admin::class);
    }
}
