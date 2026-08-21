<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Enums\BranchAddressType;
use Modules\Tenant\App\Filters\BranchAddressFilter;

class BranchAddress extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory,
        Translatable;

    protected $table = 'branch_addresses';

    /**
     * Translatable attributes.
     *
     * `address` and `label` are the only free-text, human-language fields on
     * an address. `phone`, `postal_code`, the coordinates and the geo foreign
     * keys are language-independent and stay on the base table.
     */
    public $translatedAttributes = [
        'address',
        'label',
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
}
