<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorActorType;
use Modules\Vendor\App\Enums\TenantVendorStatus;

/**
 * Append-only transition history row (DATA-003). Never updated after
 * creation — each committed `tenant_vendors` status change appends exactly
 * one of these.
 */
class TenantVendorTransition extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'tenant_vendor_transitions';

    protected $fillable = [
        'tenant_vendor_id',
        'tenant_id',
        'vendor_id',
        'from_status',
        'to_status',
        'actor_type',
        'actor_id',
        'reason',
    ];

    protected $casts = [
        'from_status' => TenantVendorStatus::class,
        'to_status' => TenantVendorStatus::class,
        'actor_type' => TenantVendorActorType::class,
    ];

    public function tenantVendor(): BelongsTo
    {
        return $this->belongsTo(TenantVendor::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }
}
