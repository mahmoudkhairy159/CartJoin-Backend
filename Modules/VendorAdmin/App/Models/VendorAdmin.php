<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Models;

use App\Traits\HasTokenVersion;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Enums\VendorRolePermissionType;
use Modules\VendorAdmin\App\Filters\VendorAdminFilter;
use Modules\VendorAdmin\App\Scopes\NotRemovedScope;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class VendorAdmin extends Authenticatable implements JWTSubject
{
    use Filterable;
    use HasFactory;
    use HasTokenVersion {
        tokenVersionRevokingAttributes as baseTokenVersionRevokingAttributes;
    }
    use Notifiable;

    protected $table = 'vendor_admins';

    protected static function booted(): void
    {
        static::addGlobalScope(new NotRemovedScope);
    }

    /**
     * Bypass the not-removed scope for restore/audit workflows that must
     * locate an already soft-removed account.
     */
    public function scopeWithRemoved(Builder $query): Builder
    {
        return $query->withoutGlobalScope(NotRemovedScope::class);
    }

    /**
     * Only soft-removed accounts, for an explicit removed-staff listing.
     */
    public function scopeOnlyRemoved(Builder $query): Builder
    {
        return $query->withoutGlobalScope(NotRemovedScope::class)->whereNotNull('deleted_by_user_at');
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'vendor_id',
        'role_id',
        'name',
        'email',
        'phone',
        'password',
        'is_active',
        'is_owner',
        'blocked',
        'login_attempts',
        'token_version',
        'last_failed_login_at',
        'last_login_at',
        'deleted_by_user_at',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'last_failed_login_at' => 'datetime',
        'last_login_at' => 'datetime',
        'deleted_by_user_at' => 'datetime',
        'login_attempts' => 'integer',
        'token_version' => 'integer',
    ];

    /**
     * role_id is a mass-assignable field but must also revoke sessions when
     * changed (privilege change), on top of the base HasTokenVersion set.
     */
    protected function tokenVersionRevokingAttributes(): array
    {
        return [...$this->baseTokenVersionRevokingAttributes(), 'role_id', 'is_owner', 'vendor_id'];
    }

    public function setPasswordAttribute($value)
    {
        $this->attributes['password'] = Hash::make($value);
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(VendorAdminFilter::class);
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
     * Get the vendor (global organization) this admin belongs to.
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    /**
     * Get the role that owns the vendor admin.
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(VendorRole::class, 'role_id');
    }

    private function assignedRole(): ?VendorRole
    {
        $role = $this->role;
        if (! $role || ! $this->role_id || ! $this->vendor_id || (int) $role->vendor_id !== (int) $this->vendor_id) {
            return null;
        }

        return (int) $role->id === (int) $this->role_id ? $role : null;
    }

    public function permissions()
    {
        return collect($this->assignedRole()?->permissions ?? []);
    }

    public function hasPermission($permission)
    {
        $role = $this->assignedRole();
        if (! $role) {
            return false;
        }
        if ($role->permission_type === VendorRolePermissionType::ALL) {
            return true;
        }

        return in_array($permission, $role->permissions ?? [], true);
    }

    /**
     * Get the OTPs associated with the vendor admin.
     */
    public function otps(): HasMany
    {
        return $this->hasMany(VendorAdminOtp::class, 'vendor_admin_id');
    }

    /**
     * The admin's optional 1:1 profile.
     */
    public function profile(): HasOne
    {
        return $this->hasOne(VendorAdminProfile::class, 'admin_id');
    }

    /**
     * The admin's single physical address (1:1 with vendor_admin_addresses).
     *
     * The unique(admin_id) index on vendor_admin_addresses enforces the 1:1 at
     * the DB level; this HasOne keeps the model layer consistent with it.
     */
    public function address(): HasOne
    {
        return $this->hasOne(VendorAdminAddress::class, 'admin_id');
    }

    /**
     * FCM tokens registered for this vendor admin (one row per device).
     */
    public function fcmTokens(): HasMany
    {
        return $this->hasMany(VendorAdminFcmToken::class);
    }
}
