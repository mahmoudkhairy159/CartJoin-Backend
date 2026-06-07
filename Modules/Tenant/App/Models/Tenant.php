<?php

namespace Modules\Tenant\App\Models;

use App\Traits\HasActiveScope;
use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Core\App\Models\WorkingHour;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Tenant\App\Filters\TenantFilter;
use Modules\TenantRoute\App\Models\RouteShift;
use Modules\TenantRoute\App\Models\TenantRoute;
use Modules\Trip\App\Models\Trip;
use Modules\User\App\Models\User;

class Tenant extends Model
{
    use Filterable,
        HasActiveScope,
        HasFactory,
        TracksUserActionsTrait,
        Translatable,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'tenants';

    protected $appends = ['image_url'];

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    public $translatedAttributes = [
        'name',
        'slug',
    ];

    protected $table = 'tenants';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'code',
        'type',
        'status',
        'email',
        'phone',
        'image',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [];

    public function modelFilter()
    {
        return $this->provideFilter(TenantFilter::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    public function scopeByType($query, $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Get all working hours associated with this Tenant through a polymorphic relationship
     */
    public function workingHours(): MorphMany
    {
        return $this->morphMany(WorkingHour::class, 'workable');
    }

    public function dayOff(): MorphMany
    {
        return $this->morphMany(WorkingHour::class, 'workable')->where('is_open', false);
    }

    public function workingDays(): MorphMany
    {
        return $this->morphMany(WorkingHour::class, 'workable')->where('is_open', true);
    }

    public function owners(): HasMany
    {
        return $this->hasMany(TenantOwner::class, 'tenant_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'tenant_id');
    }

    /**
     * Get the tenant admins for this tenant.
     */
    public function tenantAdmins(): HasMany
    {
        return $this->hasMany(TenantAdmin::class, 'tenant_id');
    }


    protected static function boot()
    {
        parent::boot();

        static::bootTracksUserActions();
    }

    public function tenantBranches(): HasMany
    {
        return $this->hasMany(TenantBranch::class, 'tenant_id');
    }


}
