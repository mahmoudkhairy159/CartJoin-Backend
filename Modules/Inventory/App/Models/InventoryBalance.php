<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Inventory\App\Filters\InventoryBalanceFilter;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;

class InventoryBalance extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'inventory_balances';

    protected $fillable = [
        'tenant_id',
        'variant_id',
        'location_id',
        'on_hand',
        'reserved',
        'low_stock_threshold',
    ];

    protected $casts = [
        'on_hand' => 'integer',
        'reserved' => 'integer',
        'low_stock_threshold' => 'integer',
    ];

    /**
     * Derived, never persisted (constitution: available = on_hand - reserved).
     * Exposed for serialization via the `available` key in API resources.
     */
    public function getAvailableAttribute(): int
    {
        return ($this->on_hand ?? 0) - ($this->reserved ?? 0);
    }

    /**
     * Eager-loaded safety check for the low-stock filter/event logic.
     */
    public function isLowStock(): bool
    {
        return $this->low_stock_threshold !== null
            && $this->available <= $this->low_stock_threshold;
    }

    public function scopeAtCheckoutLocation(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('location_id', fn ($locations) => $locations->select('id')->from('inventory_locations')
            ->whereColumn('inventory_locations.tenant_id', 'inventory_balances.tenant_id')
            ->where('is_active', 1)->orderBy('id')->limit(1));
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(InventoryBalanceFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'location_id');
    }

    /**
     * The stocked variant. `inventory_balances.variant_id` always pointed at
     * `product_variants.id`, but the relation was never declared, so every
     * balance row could only ever render a bare numeric id. Declaring it makes
     * `variant.product` (and both translation chains) eager-loadable, which is
     * what gives a stock row its product identity.
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
