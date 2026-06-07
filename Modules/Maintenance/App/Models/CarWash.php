<?php

namespace Modules\Maintenance\App\Models;

use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\State;
use Modules\Maintenance\App\Filters\CarWashFilter;

class CarWash extends Model
{
    use Filterable, HasFactory, Translatable;

    protected $table = 'car_washes';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'status',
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
        return $this->provideFilter(CarWashFilter::class);
    }

    /**
     * Get the city associated with the car wash.
     */
    public function city()
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    /**
     * Get the state associated with the car wash.
     */
    public function state()
    {
        return $this->belongsTo(State::class, 'state_id');
    }
}
