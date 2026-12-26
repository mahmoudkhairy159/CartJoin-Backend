<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasTokenVersion;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Modules\Core\App\Models\WorkingHour;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Enums\TenantRolePermissionType;
use Modules\TenantAdmin\App\Filters\TenantAdminFilter;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class TenantAdmin extends Authenticatable implements JWTSubject
{
    use BelongsToCurrentTenant;
    use HasTokenVersion {
        tokenVersionRevokingAttributes as baseTokenVersionRevokingAttributes;
    }
    use Filterable,
        HasFactory,
        Notifiable,
        TracksUserActionsTrait,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'tenant_admins';

    protected $table = 'tenant_admins';

    protected $appends = ['image_url'];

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
        'is_owner',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
        'last_login_at',
        'last_failed_login_at',
        'login_attempts',
        'token_version',
        'deleted_by_user_at',
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'birth_date' => 'date',
        'last_login_at' => 'datetime',
        'last_failed_login_at' => 'datetime',
        'deleted_by_user_at' => 'datetime',
        'login_attempts' => 'integer',
        'token_version' => 'integer',
        'branch_access_restricted' => 'boolean',
    ];

    /**
     * role_id is a mass-assignable field but must also revoke sessions when
     * changed (privilege change), on top of the base HasTokenVersion set.
     */
    protected function tokenVersionRevokingAttributes(): array
    {
        return [...$this->baseTokenVersionRevokingAttributes(), 'role_id'];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::deleting(function (TenantAdmin $tenantAdmin): void {
            $tenantAdmin->workingHours()->delete();
        });
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(TenantAdminFilter::class);
    }

    public function getJWTIdentifier(): mixed
    {
        return $this->getKey();
    }

    public function setPasswordAttribute(mixed $value): void
    {
        $this->attributes['password'] = Hash::make($value);
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    // ── Relations ──────────────────────────────────────────────────────────────

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeEligible(Builder $query): Builder
    {
        return $query->where('is_active', 1)->where('blocked', 0)->whereNull('deleted_by_user_at');
    }

    public function canAccessWorkspace(): bool
    {
        return (bool) $this->is_active && ! $this->blocked && $this->deleted_by_user_at === null;
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(TenantRole::class, 'role_id');
    }

    public function profile(): HasOne
    {
        return $this->hasOne(TenantAdminProfile::class, 'admin_id');
    }

    /**
     * The admin's single physical address (1:1 with tenant_admin_addresses).
     *
     * The unique(admin_id) index on tenant_admin_addresses enforces the 1:1 at
     * the DB level; this HasOne keeps the model layer consistent with it.
     */
    public function address(): HasOne
    {
        return $this->hasOne(TenantAdminAddress::class, 'admin_id');
    }

    public function otps(): HasMany
    {
        return $this->hasMany(TenantOTP::class, 'admin_id');
    }

    public function fcmTokens(): HasMany
    {
        return $this->hasMany(TenantAdminFcmToken::class);
    }

    public function workingHours(): MorphMany
    {
        return $this->morphMany(WorkingHour::class, 'workable');
    }

    public function workingDays(): MorphMany
    {
        return $this->morphMany(WorkingHour::class, 'workable')->where('is_open', true);
    }

    public function dayOff(): MorphMany
    {
        return $this->morphMany(WorkingHour::class, 'workable')->where('is_open', false);
    }

    // ── Permissions ─────────────────────────────────────────────────────────────

    private function assignedRole(): ?TenantRole
    {
        $role = $this->role;
        if (! $role || ! $this->role_id || ! $this->tenant_id || (int) $role->tenant_id !== (int) $this->tenant_id) {
            return null;
        }

        return (int) $role->id === (int) $this->role_id ? $role : null;
    }

    public function permissions(): Collection
    {
        return collect($this->assignedRole()?->permissions ?? []);
    }

    public function hasPermission(string $permission): bool
    {
        $role = $this->assignedRole();
        if (! $role) {
            return false;
        }

        if ($role->permission_type === TenantRolePermissionType::ALL) {
            return true;
        }

        return in_array($permission, $role->permissions ?? [], true);
    }

    // ── Notifications ──────────────────────────────────────────────────────────

    public function routeNotificationForFcm(): array|string
    {
        return $this->fcmTokens()->pluck('token')->toArray();
    }
}
