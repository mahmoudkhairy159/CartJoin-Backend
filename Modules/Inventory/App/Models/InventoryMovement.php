<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Product\App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Inventory\App\Enums\InventoryMovementType;
use Modules\Inventory\App\Filters\InventoryMovementFilter;
use Modules\Tenant\App\Models\Tenant;

class InventoryMovement extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'inventory_movements';

    protected $fillable = [
        'tenant_id',
        'variant_id',
        'location_id',
        'type',
        'quantity',
        'reason',
        'reference_type',
        'reference_id',
        'created_by_id',
        'created_by_type',
        // `created_at` intentionally NOT mass-assignable: append-only audit log
        // is timestamped by the database (useCurrent) to prevent backdating.
    ];

    protected $casts = [
        'quantity' => 'integer',
        'created_at' => 'datetime',
        'type' => InventoryMovementType::class,
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(InventoryMovementFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'location_id');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }
}
