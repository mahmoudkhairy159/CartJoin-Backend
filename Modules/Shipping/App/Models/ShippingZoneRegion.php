<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Pivot row linking a ShippingZone to a single Area entity (Country, State,
 * or City) via the standard Laravel polymorphic interface.
 *
 * regionable_type stores the short morph alias ("country", "state", "city")
 * registered in ShippingServiceProvider::boot() — not the FQCN — keeping the
 * column compact and rename-safe.
 */
class ShippingZoneRegion extends Model
{
    public $timestamps = false;

    protected $table = 'shipping_zone_regions';

    protected $fillable = [
        'shipping_zone_id',
        'regionable_type',
        'regionable_id',
    ];

    public function shippingZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'shipping_zone_id');
    }

    public function regionable(): MorphTo
    {
        return $this->morphTo();
    }
}
