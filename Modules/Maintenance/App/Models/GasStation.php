<?php

namespace Modules\Maintenance\App\Models;

use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\State;
use Modules\Maintenance\App\Filters\GasStationFilter;
use Modules\Maintenance\App\Models\FuelBrand;

class GasStation extends Model
{
    use Filterable, HasFactory, Translatable;

    protected $table = 'gas_stations';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'is_petrol',
        'is_gas',
        'status',
        'fuel_brand_id',
        'state_id',
        'city_id',
        'address',
        'latitude',
        'longitude',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'is_petrol' => 'boolean',
        'is_gas' => 'boolean',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',


    ];

    /**
     * The attributes that are translatable.
     *
     * @var array<int, string>
     */
    public $translatedAttributes = [
        'title',
    ];

    public function modelFilter()
    {
        return $this->provideFilter(GasStationFilter::class);
    }

    /**
     * Get the city associated with the gas station.
     */
    public function city()
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    /**
     * Get the state associated with the gas station.
     */
    public function state()
    {
        return $this->belongsTo(State::class, 'state_id');
    }

    /**
     * Get the fuel brand associated with the gas station.
     */
    public function fuelBrand()
    {
        return $this->belongsTo(FuelBrand::class, 'fuel_brand_id');
    }
}