<?php

namespace Modules\User\App\Models;

use App\Traits\HasActiveScope;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Modules\BaseModule\App\Enums\LocaleEnum;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Filters\UserFilter;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use Filterable,
        HasActiveScope,
        HasFactory,
        Notifiable,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'users';

    protected $appends = ['image_url'];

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
        'is_active',
        'blocked',
        'must_change_password',
        'image',
        'preferable_language',
        'dark_mode',
        'registered_from',
        'login_attempts',
        'last_failed_login_at',
        'last_login_at',
        'verified_at',
        'phone_verified_at',
        'deleted_by_user_at',
        'tenant_id',
        // Audit morphs — the migration defines nullableMorphs('created_by')
        // and nullableMorphs('updated_by'), producing created_by_id/_type and
        // updated_by_id/_type columns. Mass-assign both halves explicitly.
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'last_login_at' => 'datetime',
        'last_failed_login_at' => 'datetime',
        'verified_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'pending_phone_requested_at' => 'datetime',
        'must_change_password' => 'integer',
        'preferable_language' => LocaleEnum::class,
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
        return [];
    }

    public function setPasswordAttribute($value): void
    {
        if ($value) {
            $this->attributes['password'] = Hash::make($value);
        }
    }

    /**
     * Apply the filter to the model.
     *
     * @return mixed
     */
    public function modelFilter()
    {
        return $this->provideFilter(UserFilter::class);
    }

    /****************************  Notification  *************************************************/
    public function routeNotificationForFcm()
    {

        return $this->fcmTokens()->pluck('token')->toArray() ?? '';
    }

    public function fcmTokens()
    {
        return $this->hasMany(FcmToken::class);
    }

    /**************************** Relationships  *************************************************/

    public function addresses(): HasMany
    {
        return $this->hasMany(UserAddress::class);
    }

    public function defaultShippingAddress(): HasOne
    {
        return $this->hasOne(UserAddress::class)->where('is_default_shipping', 1);
    }

    public function defaultBillingAddress(): HasOne
    {
        return $this->hasOne(UserAddress::class)->where('is_default_billing', 1);
    }

    public function otps()
    {
        return $this->hasMany(OTP::class, 'user_id');
    }

    public function authProviders()
    {
        return $this->hasMany(UserAuthProvider::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Polymorphic audit relation: the admin/tenant-admin that created this user.
     * Backed by the nullableMorphs('created_by') columns (created_by_id + created_by_type).
     */
    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Polymorphic audit relation: the admin/tenant-admin that last updated this user.
     * Backed by the nullableMorphs('updated_by') columns (updated_by_id + updated_by_type).
     */
    public function updatedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
