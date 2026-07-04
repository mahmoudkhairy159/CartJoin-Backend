<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingZoneTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'shipping_zone_translations';

    protected $fillable = [
        'shipping_zone_id',
        'locale',
        'name',
    ];
}
