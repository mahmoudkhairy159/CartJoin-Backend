<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Inventory\App\Enums\InventoryAdjustmentStatus;
use Modules\Inventory\App\Filters\InventoryAdjustmentFilter;
use Modules\Tenant\App\Models\Tenant;

class InventoryAdjustment extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'inventory_adjustments';

    protected $casts = [
        'status' => InventoryAdjustmentStatus::class,
    ];

    protected $fillable = [
        'tenant_id',
        'location_id',
        'reason',
        'notes',
        'status',
        'created_by_id',
        'created_by_type',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(InventoryAdjustmentFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'location_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryAdjustmentItem::class, 'adjustment_id');
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }
}
