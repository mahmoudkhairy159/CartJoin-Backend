<?php

namespace Modules\Tenant\App\Models;

use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Tenant\App\Filters\TenantBranchFilter;

class TenantBranch extends Model
{
    use Filterable, HasFactory, TracksUserActionsTrait, Translatable;

    protected $table = 'tenant_branches';

    /**
     * Translatable attributes.
     */
    public $translatedAttributes = [
        'name',
        'slug',
    ];

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'tenant_id',
        'address',
        'latitude',
        'longitude',
        'phone',
        'email',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [];

    /**
     * Tenant relationship.
     */
    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function modelFilter()
    {
        return $this->provideFilter(TenantBranchFilter::class);
    }

    protected static function boot()
    {
        parent::boot();

        static::bootTracksUserActions();
    }
}
