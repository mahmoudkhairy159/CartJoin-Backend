<?php

namespace Modules\Maintenance\App\Models;

use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Maintenance\App\Filters\FuelBrandFilter;

class FuelBrand extends Model
{
    use Filterable, HasFactory, Translatable;

    protected $table = 'fuel_brands';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'status',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [];

    /**
     * The attributes that are translatable.
     *
     * @var array<int, string>
     */
    public $translatedAttributes = [
        'title',
        'description',
    ];

    public function modelFilter()
    {
        return $this->provideFilter(FuelBrandFilter::class);
    }

    /**
     * Get the gas stations associated with this fuel brand.
     */
    public function gasStations()
    {
        return $this->hasMany(GasStation::class, 'fuel_brand_id');
    }
}
