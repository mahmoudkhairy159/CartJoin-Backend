<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Traits\HasActiveScope;
use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Core\App\Models\WorkingHour;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Tenant\App\Filters\TenantFilter;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\TenantVendor;
use Stancl\Tenancy\Contracts\Tenant as TenantContract;
use Stancl\Tenancy\Database\Concerns\HasScopedValidationRules;
use Throwable;

class Tenant extends Model implements TenantContract
{
    use Filterable,
        HasActiveScope,
        HasFactory,
        HasScopedValidationRules,
        TracksUserActionsTrait,
        Translatable,
        UploadFileTrait;

    /** @var array<string, mixed> */
    private array $tenancyInternal = [];

    public const FILES_DIRECTORY = 'tenants';

    protected $appends = ['image_url'];

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    public $translatedAttributes = [
        'name',
        'slug',
    ];

    protected $table = 'tenants';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'code',
        'type',
        'is_active',
        'email',
        'phone',
        'image',
        'launch_required',
        'provisioning_key',
        'provisioning_fingerprint',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'archived_at' => 'immutable_datetime',
        'lifecycle_changed_at' => 'immutable_datetime',
        'lifecycle_version' => 'integer',
        'launch_required' => 'boolean',
        'launched_at' => 'immutable_datetime',
    ];

    protected $hidden = ['provisioning_key', 'provisioning_fingerprint'];

    public function lifecycleState(): string
    {
        if ($this->archived_at !== null) {
            return 'archived';
        }

        return (int) $this->is_active === 1 ? 'active' : 'suspended';
    }

    public function awaitsLaunch(): bool
    {
        return $this->launch_required && $this->launched_at === null;
    }

    protected static function booted(): void
    {
        static::deleting(function (Tenant $tenant): void {
            $tenant->workingHours()->delete();
        });
    }

    /** Keep synchronous deletion listeners and database cascades atomic. */
    public function delete(): ?bool
    {
        if (! $this->exists) {
            return parent::delete();
        }

        $connection = $this->getConnection();
        $connection->beginTransaction();

        try {
            // Hold the tenant before listeners remove its dependents so a new
            // tenant-owned row cannot appear before the final cascade.
            $this->newModelQuery()->whereKey($this->getKey())->lockForUpdate()->first();
            $deleted = parent::delete();

            if ($deleted) {
                $connection->commit();
            } else {
                $connection->rollBack();
            }

            return $deleted;
        } catch (Throwable $e) {
            $connection->rollBack();

            throw $e;
        }
    }

    public function getTenantKeyName(): string
    {
        return $this->getKeyName();
    }

    public function getTenantKey(): int
    {
        return (int) $this->getKey();
    }

    public function getInternal(string $key): mixed
    {
        return $this->tenancyInternal[$key] ?? null;
    }

    public function setInternal(string $key, mixed $value): static
    {
        $this->tenancyInternal[$key] = $value;

        return $this;
    }

    public function run(callable $callback): mixed
    {
        return app(TenantContextInterface::class)->run(
            $this,
            Surface::CONSOLE,
            Origin::UNIT_OF_WORK,
            $callback,
        );
    }

    public function modelFilter()
    {
        return $this->provideFilter(TenantFilter::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    public function scopeByType($query, $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Get all working hours associated with this Tenant through a polymorphic relationship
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

    public function owners(): HasMany
    {
        return $this->hasMany(TenantAdmin::class, 'tenant_id')->where('is_owner', true);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_customers', 'tenant_id', 'user_id');
    }

    /** First registration attribution, independent of current store customers. */
    public function signupCustomers(): HasMany
    {
        return $this->hasMany(User::class, 'tenant_id')->where('is_guest', 0);
    }

    /**
     * Get the tenant admins for this tenant.
     */
    public function tenantAdmins(): HasMany
    {
        return $this->hasMany(TenantAdmin::class, 'tenant_id');
    }

    public function tenantBranches(): HasMany
    {
        return $this->hasMany(TenantBranch::class, 'tenant_id');
    }

    public function tenantVendors(): HasMany
    {
        return $this->hasMany(TenantVendor::class, 'tenant_id');
    }
}
