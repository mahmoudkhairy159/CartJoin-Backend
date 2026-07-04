<?php

declare(strict_types=1);

namespace Modules\Cart\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Cart\App\Filters\CartItemFilter;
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
     * Availability predicate mirroring Wishlist: variant exists, is active,
     * and has an active parent product.
     */
    public function isAvailable(): bool
    {
        return $this->variant !== null
            && (bool) $this->variant->is_active
            && $this->variant->product !== null
            && (bool) $this->variant->product->is_active;
    }

    /**
     * Human-readable issue codes for this line. Surfaced in the resource as
     * `issues[]`; the Order module will block checkout on non-empty arrays.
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

        if ($this->variant->product === null || ! (bool) $this->variant->product->is_active) {
            $issues[] = 'product-inactive';
        }

        return $issues;
    }
}
