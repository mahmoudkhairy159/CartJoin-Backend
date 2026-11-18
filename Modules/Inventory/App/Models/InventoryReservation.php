<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Inventory\App\Enums\InventoryReleaseBlockReason;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Filters\InventoryReservationFilter;
use Modules\Tenant\App\Models\Tenant;

class InventoryReservation extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'inventory_reservations';

    protected $fillable = [
        'tenant_id',
        'variant_id',
        'location_id',
        'referenceable_type',
        'referenceable_id',
        'quantity',
        'expires_at',
        'release_blocked_at',
        'release_blocked_reason',
        'status',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'release_blocked_at' => 'immutable_datetime',
        'release_blocked_reason' => InventoryReleaseBlockReason::class,
        'expires_at' => 'datetime',
        'status' => InventoryReservationStatus::class,
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(InventoryReservationFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'location_id');
    }

    public function referenceable(): MorphTo
    {
        return $this->morphTo();
    }
}
