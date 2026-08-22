<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Area\App\Models\State;
use Modules\Tenant\App\Enums\BranchAddressType;
use Modules\Tenant\App\Filters\BranchAddressFilter;

class BranchAddress extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        Translatable;

    protected $table = 'branch_addresses';

    /**
     * Translatable attributes.
     *
     * `address` is the only free-text, human-language field. `phone`,
     * `postal_code`, the coordinates and the geo foreign keys are
     * language-independent and stay on the base table.
     */
    public $translatedAttributes = [
        'address',
    ];

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'type',
        'phone',
        'latitude',
        'longitude',
        'city_id',
        'state_id',
        'country_id',
        'postal_code',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'type' => BranchAddressType::class,
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(BranchAddressFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(TenantBranch::class, 'branch_id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
