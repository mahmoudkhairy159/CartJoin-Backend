<?php

declare(strict_types=1);

namespace Modules\Tax\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Tax\App\Filters\TaxZoneFilter;
use Modules\Tenant\App\Models\Tenant;

class TaxZone extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'tax_zones';

    protected $fillable = [
        'tenant_id',
        'name',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(TaxZoneFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function regions(): HasMany
    {
        return $this->hasMany(TaxZoneRegion::class, 'tax_zone_id');
    }

    public function rates(): HasMany
    {
        return $this->hasMany(TaxRate::class, 'tax_zone_id');
    }
}
