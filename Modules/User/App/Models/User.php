<?php

declare(strict_types=1);

namespace Modules\User\App\Models;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Scopes\NotSelfDeletedScope;
use App\Traits\HasActiveScope;
use App\Traits\HasTokenVersion;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Modules\PriceList\App\Models\UserGroup;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Casts\PreferredLanguageCast;
use Modules\User\App\Filters\UserFilter;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use Filterable,
        HasActiveScope,
        HasFactory,
        HasTokenVersion,
        Notifiable,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'users';

    protected $appends = ['image_url'];
    protected $hidden = ['password', 'remember_token', 'erasure_photo_path'];

    /**
     * BUG-003 — self-deleted accounts are hidden from every ordinary query
     * by default. Use `User::withoutGlobalScope(NotSelfDeletedScope::class)`
     * only in the explicit, authorized restoration path.
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new NotSelfDeletedScope);
    }

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'is_guest',
        'guest_phone',
        'guest_email',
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
        'token_version',
        'last_failed_login_at',
        'last_login_at',
        'verified_at',
        'phone_verified_at',
        'deleted_by_user_at',
        'tenant_id',
        // Default address pointers — nullable, soft references to
        // user_addresses.id (no FK constraint; see the users migration).
        'default_shipping_address_id',
        'default_billing_address_id',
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
        'email_verified_at' => 'datetime',
        'deleted_by_user_at' => 'datetime',
        'account_erased_at' => 'datetime',
        'pending_phone_requested_at' => 'datetime',
        'must_change_password' => 'integer',
        'preferable_language' => PreferredLanguageCast::class,
        'token_version' => 'integer',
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

    public function tenantCustomers(): HasMany
    {
        return $this->hasMany(TenantCustomer::class);
    }

    public function currentStoreRelationship(): ?TenantCustomer
    {
        $tenantId = app(TenantContextInterface::class)->id();

        return $tenantId === null ? null : $this->tenantCustomers()->where('tenant_id', $tenantId)->first();
    }

    public function getDefaultShippingAddressIdAttribute(): ?int
    {
        return $this->currentStoreRelationship()?->default_shipping_address_id;
    }

    public function getDefaultBillingAddressIdAttribute(): ?int
    {
        return $this->currentStoreRelationship()?->default_billing_address_id;
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(UserAddress::class);
    }

    public function defaultShippingAddress(): BelongsTo
    {
        return $this->belongsTo(UserAddress::class, 'default_shipping_address_id');
    }

    public function defaultBillingAddress(): BelongsTo
    {
        return $this->belongsTo(UserAddress::class, 'default_billing_address_id');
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
     * Audit morphs (nullableMorphs('created_by')/('updated_by') on the users
     * table). Read-only display relations for the admin detail screen —
     * `UserResource` serializes them behind `whenLoaded`. Typically an Admin
     * or TenantAdmin; the resource emits a snake_cased `type` basename so
     * clients never see the raw PHP FQCN.
     */
    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function updatedBy(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Inverse of UserGroup::users() — the groups this customer belongs to.
     */
    public function userGroups(): BelongsToMany
    {
        return $this->belongsToMany(UserGroup::class, 'user_group_members', 'user_id', 'user_group_id');
    }
}
