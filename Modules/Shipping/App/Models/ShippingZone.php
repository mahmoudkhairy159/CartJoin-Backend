<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Shipping\App\Filters\ShippingZoneFilter;
use Modules\Tenant\App\Models\Tenant;

class ShippingZone extends Model
{
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'shipping_zones';

    protected $fillable = [
        'tenant_id',
        'name',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ShippingZoneFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function regions(): HasMany
    {
        return $this->hasMany(ShippingZoneRegion::class, 'shipping_zone_id');
    }

    public function methods(): HasMany
    {
        return $this->hasMany(ShippingMethod::class, 'shipping_zone_id');
    }
}
