<?php

namespace Modules\Maintenance\App\Models;

use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\State;
use Modules\Maintenance\App\Filters\ServiceCenterFilter;

class ServiceCenter extends Model
{
    use Filterable, HasFactory, Translatable;

    protected $table = 'service_centers';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'is_periodic',
        'is_critical',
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
        'is_periodic' => 'boolean',
        'is_critical' => 'boolean',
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
        return $this->provideFilter(ServiceCenterFilter::class);
    }

    /**
     * Get the city associated with the area.
     */
    public function city()
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    /**
     * Get the state associated with the service center.
     */
    public function state()
    {
        return $this->belongsTo(State::class, 'state_id');
    }
}