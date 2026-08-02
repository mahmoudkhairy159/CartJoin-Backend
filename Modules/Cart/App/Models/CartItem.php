<?php

declare(strict_types=1);

namespace Modules\Cart\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Cart\App\Filters\CartItemFilter;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;

class CartItem extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'cart_items';

    protected $fillable = [
        'cart_id',
        'tenant_id',
        'variant_id',
        'quantity',
        'unit_price',
        'unit_discount',
        'tax_amount',
        'line_total',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'unit_discount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'line_total' => 'decimal:2',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(CartItemFilter::class);
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class, 'cart_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Soft reference to ProductVariant. Variant rows may be deactivated or
     * hard-deleted; the cart line is retained and surfaced as unavailable.
     * No DB-level FK constraint exists on variant_id by design.
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /**
     * Availability predicate: variant exists, is active, its product exists
     * and is ACTIVE (ProductStatus enum, not a non-existent is_active column),
     * and both the variant and its product belong to the same tenant as this
     * cart item (Constitution Principle I).
     */
    public function isAvailable(): bool
    {
        return $this->variant !== null
            && (bool) $this->variant->is_active
            && $this->variant->product !== null
            && $this->variant->product->status === ProductStatus::ACTIVE
            && (int) $this->variant->tenant_id === (int) $this->tenant_id
            && (int) $this->variant->product->tenant_id === (int) $this->tenant_id;
    }

    /**
     * Human-readable issue codes for this line. Surfaced in the resource as
     * `issues[]`; the Order module will block checkout on non-empty arrays.
     *
     * Codes: variant-deleted, variant-inactive, product-inactive,
     *        product-cross-tenant, insufficient-stock.
     *
     * @return list<string>
     */
    public function issues(): array
    {
        $issues = [];

        if ($this->variant === null) {
            $issues[] = 'variant-deleted';

            return $issues;
        }

        if (! (bool) $this->variant->is_active) {
            $issues[] = 'variant-inactive';
        }

        if ($this->variant->product === null) {
            $issues[] = 'product-inactive';
        } elseif ($this->variant->product->status !== ProductStatus::ACTIVE) {
            $issues[] = 'product-inactive';
        }

        // Cross-tenant check (Principle I)
        if (
            (int) $this->variant->tenant_id !== (int) $this->tenant_id
            || ($this->variant->product !== null
                && (int) $this->variant->product->tenant_id !== (int) $this->tenant_id)
        ) {
            $issues[] = 'product-cross-tenant';
        }

        // Stock-integrity check (fail open — no issue if Inventory is unresolvable)
        try {
            $inventory = app(InventoryServiceInterface::class);
            $balance = $inventory->getBalance((int) $this->variant_id, (int) $this->tenant_id);

            if ($balance !== null) {
                $available = (int) ($balance->available ?? 0);

                if ((int) $this->quantity > $available) {
                    $issues[] = 'insufficient-stock';
                }
            }
        } catch (\Throwable) {
            // Inventory module disabled or unbound — emit no issue (fail open).
        }

        return $issues;
    }
}
