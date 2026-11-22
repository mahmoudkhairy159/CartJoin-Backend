<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorActorType;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Filters\TenantVendorFilter;

class TenantVendor extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'tenant_vendors';

    protected $fillable = [
        'tenant_id',
        'vendor_id',
        'status',
        'commission_percentage',
        'approved_by_id',
        'approved_by_type',
        'approved_at',
        'first_approved_by_id',
        'first_approved_by_type',
        'first_approved_at',
        'notes',
        'fulfillment_settings',
    ];

    protected $casts = [
        'status' => TenantVendorStatus::class,
        'commission_percentage' => 'decimal:2',
        'fulfillment_settings' => 'array',
        'approved_by_type' => TenantVendorActorType::class,
        'approved_at' => 'datetime',
        'first_approved_by_type' => TenantVendorActorType::class,
        'first_approved_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(TenantVendorFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function transitions(): HasMany
    {
        return $this->hasMany(TenantVendorTransition::class)->orderBy('created_at');
    }
}
