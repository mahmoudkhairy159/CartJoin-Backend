<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShippingZoneRegion extends Model
{
    public $timestamps = false;

    protected $table = 'shipping_zone_regions';

    protected $fillable = [
        'shipping_zone_id',
        'region_type',
        'region_id',
    ];

    public function shippingZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'shipping_zone_id');
    }
}
