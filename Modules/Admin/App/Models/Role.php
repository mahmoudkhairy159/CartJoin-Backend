<?php

namespace Modules\Admin\App\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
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
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $attributes = [
    ];

    protected $casts = [
        'permissions' => 'array',
    ];

    /**
     * Get the admins.
     */
    public function admins()
    {
        return $this->hasMany(Admin::class);
    }
}
