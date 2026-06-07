<?php

namespace Modules\Maintenance\App\Models;

use Illuminate\Database\Eloquent\Model;

class FuelBrandTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'fuel_brand_translations';

    protected $fillable = [
        'fuel_brand_id',
        'locale',
        'title',
        'description',
    ];

    public function fuelBrand()
    {
        return $this->belongsTo(FuelBrand::class, 'fuel_brand_id');
    }
}

