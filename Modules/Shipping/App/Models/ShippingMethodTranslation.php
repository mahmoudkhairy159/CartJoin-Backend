<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingMethodTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'shipping_method_translations';

    protected $fillable = [
        'shipping_method_id',
        'locale',
        'name',
        'description',
    ];
}
