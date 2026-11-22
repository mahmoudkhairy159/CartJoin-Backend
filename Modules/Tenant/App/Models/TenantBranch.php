<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Tenant\App\Filters\TenantBranchFilter;

class TenantBranch extends Model
{
    use BelongsToCurrentTenant;
    use Filterable, TracksUserActionsTrait, Translatable;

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
        'phone',
        'email',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $attributes = ['status' => 1, 'is_pickup_point' => 0];

    protected $casts = [
        'status' => TenantBranchStatus::class,
        'default_for_tenant_id' => 'integer',
        'is_pickup_point' => 'boolean',
        'working_hours' => 'array',
    ];

    /**
     * Tenant relationship.
     */
    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * The branch's single physical address (1:1 with branch_addresses).
     *
     * The unique(branch_id) index on branch_addresses enforces the 1:1 at the
     * DB level; this HasOne keeps the model layer consistent with it.
     */
    public function address(): HasOne
    {
        return $this->hasOne(BranchAddress::class, 'branch_id');
    }

    public function modelFilter()
    {
        return $this->provideFilter(TenantBranchFilter::class);
    }
}
