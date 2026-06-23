<?php

namespace Modules\Tenant\App\Models;

use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Modules\Core\App\Models\WorkingHour;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Tenant\App\Filters\TenantAdminFilter;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class TenantAdmin extends Authenticatable implements JWTSubject
{
    use Filterable,
        HasFactory,
        Notifiable,
        TracksUserActionsTrait,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'tenant_admins';

    protected $appends = ['image_url'];

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    protected $table = 'tenant_admins';

    protected $fillable = [
        'tenant_id',
        'role_id',
        'name',
        'username',
        'email',
        'phone',
        'password',
        'birth_date',
        'image',
        'email_verified_at',
        'phone_verified_at',
        'is_active',
        'blocked',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
        'last_login_at',
        'last_failed_login_at',
        'login_attempts',
        'deleted_by_user_at',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'birth_date' => 'date',
        'last_login_at' => 'datetime',
        'last_failed_login_at' => 'datetime',
        'login_attempts' => 'integer',

    ];

    public function setPasswordAttribute($value)
    {
        $this->attributes['password'] = Hash::make($value);
    }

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
        return [];
    }

    public function modelFilter()
    {
        return $this->provideFilter(TenantAdminFilter::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function role()
    {
        return $this->belongsTo(TenantRole::class, 'role_id');
    }

    public function permissions()
    {
        return collect($this->role->permissions);
    }

    public function hasPermission($permission)
    {
        if ($this->role->permission_type == TenantRole::PERMISSION_TYPE_ALL) {
            return true;
        }
        if ($this->role->permission_type == TenantRole::PERMISSION_TYPE_CUSTOM && ! $this->role->permissions) {
            return false;
        }
        if (in_array($permission, $this->role->permissions)) {
            return true;
        }

        return false;
    }

    /**
     * Get all working hours associated with this TenantAdmin through a polymorphic relationship
     */
    public function workingHours(): MorphMany
    {
        return $this->morphMany(WorkingHour::class, 'workable');
    }

    public function dayOff(): MorphMany
    {
        return $this->morphMany(WorkingHour::class, 'workable')->where('is_open', false);
    }

    public function workingDays(): MorphMany
    {
        return $this->morphMany(WorkingHour::class, 'workable')->where('is_open', true);
    }

    protected static function boot()
    {
        parent::boot();

        static::bootTracksUserActions();
    }

    /****************************  Notification  *************************************************/
    public function routeNotificationForFcm()
    {

        return $this->fcmTokens()->pluck('token')->toArray() ?? '';
    }

    public function fcmTokens()
    {
        return $this->hasMany(TenantAdminFcmToken::class);
    }

    /**
     * Get the notificationSettings associated with the User
     */
    public function notificationSettings(): HasOne
    {
        return $this->hasOne(TenantAdminNotificationSetting::class, 'tenant_admin_id');
    }

    /**
     * Get the profile associated with the admin.
     */
    public function profile(): HasOne
    {
        return $this->hasOne(TenantAdminProfile::class, 'admin_id');
    }

    /**
     * Get the OTPs associated with the admin.
     */
    public function otps(): HasMany
    {
        return $this->hasMany(TenantOTP::class, 'admin_id');
    }
}
