<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Filters\InventoryBalanceFilter;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Contracts\VendorFulfillmentInterface;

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

    public function scopeAtCheckoutLocation(Builder $query): Builder
    {
        $location = InventoryLocation::query()->select('inventory_locations.id')
            ->whereColumn('inventory_locations.tenant_id', 'inventory_balances.tenant_id')
            ->availableForCheckout()->inCheckoutOrder()->limit(1);

        $vendor = DB::table('product_variants as variant')
            ->join('products as product', fn ($join) => $join->on('product.id', '=', 'variant.product_id')
                ->on('product.tenant_id', '=', 'variant.tenant_id'))
            ->whereColumn('variant.id', 'inventory_balances.variant_id')
            ->whereColumn('variant.tenant_id', 'inventory_balances.tenant_id')->select('product.vendor_id');
        app(VendorFulfillmentInterface::class)->scopeLocations($location, $vendor);

        return $query->where('inventory_balances.location_id', $location->toBase());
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
