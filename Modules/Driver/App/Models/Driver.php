<?php

namespace Modules\Driver\App\Models;

use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Modules\Admin\App\Models\Admin;
use Modules\Driver\App\Filters\DriverFilter;
use Modules\Vehicle\App\Models\Vehicle;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class Driver extends Authenticatable implements JWTSubject
{
    use Filterable, HasFactory, Notifiable,  UploadFileTrait;

    public const FILES_DIRECTORY = 'drivers';

    protected $appends = ['image_url', 'rating'];

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'username',
        'phone',
        'normalized_phone',
        'pending_phone',
        'pending_phone_requested_at',
        'email',
        'password',
        'must_change_password',
        'status',
        'blocked',
        'image',
        'preferable_language',
        'last_login_at',
        'email_verified_at',
        'phone_verified_at',
        'token_version',
        'created_by',
        'updated_by',
        'deleted_by_user_at',
    ];

    protected $casts = [
        'last_login_at' => 'datetime',
        'email_verified_at' => 'datetime',
        'last_failed_login_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'pending_phone_requested_at' => 'datetime',
        'must_change_password' => 'boolean',
    ];

    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     *
     * @return mixed
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims()
    {
        return [
            'token_version' => $this->token_version,
        ];
    }

    public function setPasswordAttribute($value)
    {
        $this->attributes['password'] = Hash::make($value);
    }

    /**
     * Apply the filter to the model.
     *
     * @return mixed
     */
    public function modelFilter()
    {
        return $this->provideFilter(DriverFilter::class);
    }

    /****************************  Notification  *************************************************/
    public function getRatingAttribute()
    {
        $avg = $this->feedbacks()->avg('driver_rating');

        return $avg !== null
            ? round((float) $avg, 2)
            : 0.00;
    }

    public function routeNotificationForFcm()
    {

        return $this->fcmTokens()->pluck('token')->toArray() ?? '';
    }

    /**
     * Get the notificationSettings associated with the Driver
     */
    public function notificationSettings(): HasOne
    {
        return $this->hasOne(DriverNotificationSetting::class, 'driver_id');
    }

    public function otps()
    {
        return $this->hasMany(DriverOTP::class, 'driver_id');
    }

    public function authProviders()
    {
        return $this->hasMany(\Modules\Driver\App\Models\DriverAuthProvider::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    /**
     * Get the license associated with the driver profile's driver.
     *
     * @return HasOne
     */
    public function license()
    {
        return $this->hasOne(DriverLicense::class, 'driver_id');
    }

    /**
     * Get the profile associated with the driver.
     *
     * @return HasOne
     */
    public function profile()
    {
        return $this->hasOne(DriverProfile::class, 'driver_id');
    }



    /**
     * Get the vehicle assigned to the driver.
     * A driver has one vehicle at a time.
     *
     * @return HasOne
     */
    public function vehicle()
    {
        return $this->hasOne(Vehicle::class, 'driver_id');
    }





    public function fcmTokens()
    {
        return $this->hasMany(DriverFcmToken::class);
    }

    public function sessions()
    {
        return $this->hasMany(DriverSession::class);
    }


    /**
     * Get the service routes for this driver.
     */
    public function serviceRoutes(): HasMany
    {
        return $this->hasMany(\Modules\Maintenance\App\Models\ServiceRoute::class);
    }

    /**
     * Get the maintenance routes for this driver.
     */
    public function maintenanceRoutes(): HasMany
    {
        return $this->hasMany(\Modules\Maintenance\App\Models\MaintenanceRoute::class);
    }

    public function scopeByRating($query, int $rating)
    {
        return $query->where('rating', $rating);
    }


}
