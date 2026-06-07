<?php

namespace Modules\Driver\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;

class DriverProfile extends Model
{
    use HasFactory;

    protected $table = 'driver_profiles';

    protected $fillable = [
        'driver_id',
        'preferred_locale',
        'dark_mode',
        'bio',
        'preferences',
        'additional_information',
        'date_of_birth',
        'nationality',
        'national_id',
        'home_area',
        'address',
        'address_latitude',
        'address_longitude',
        'parking_address',
        'parking_latitude',
        'parking_longitude',
        'emergency_contact',
        'alternate_number',
    ];

    protected $casts = [
        'preferences' => 'array',
        'additional_information' => 'array',
        'date_of_birth' => 'date',


    ];

    /**
     * Get the driver that owns the profile.
     */
    public function driver()
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    /**
     * Get the home area (city) for the driver profile.
     */
    public function homeArea()
    {
        return $this->belongsTo(City::class, 'home_area');
    }

    /**
     * Get the nationality (country) for the driver profile.
     */
    public function nationalityCountry()
    {
        return $this->belongsTo(Country::class, 'nationality');
    }
}
