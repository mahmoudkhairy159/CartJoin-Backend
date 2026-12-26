<?php

declare(strict_types=1);

namespace Modules\Cart\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Cart\App\Filters\CartItemFilter;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;

class CartItem extends Model
{
    use BelongsToCurrentTenant;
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
        'flash_sale_offer' => 'array',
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

    /** Retain stale lines as unavailable without loading another store's catalog. */
    public function scopeWithTenantCatalog(Builder $query, int $tenantId, bool $details = false): Builder
    {
        return $query->with(['variant' => fn ($variant) => $variant->where('tenant_id', $tenantId)->with([
            'product' => fn ($product) => $product->where('tenant_id', $tenantId)
                ->when($details, fn ($product) => $product->with(['translations', 'vendor.translations'])),
            ...($details ? [
                'image' => fn ($image) => $image->whereHas('product', fn ($product) => $product->where('tenant_id', $tenantId)),
            ] : []),
        ])]);
    }

    /** Availability from the line's tenant, variant state, and publication. */
    public function isAvailable(): bool
    {
        return $this->issues() === [];
    }

    /**
     * Static issue codes for this line. Surfaced in the resource as `issues[]`;
     * the Order module will block checkout on non-empty arrays.
     *
     * Codes: variant-deleted, variant-inactive, product-inactive,
     *        product-cross-tenant, product-unavailable.
     *
     * The `insufficient-stock` code is injected by the service layer
     * (CartService::validate()), not here — the model must not resolve
     * services from the container.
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

        $product = $this->variant->product;
        if ($product === null || $product->status !== ProductStatus::ACTIVE) {
            $issues[] = 'product-inactive';
        } elseif (($product->vendor_id !== null || $product->published_at !== null) && ! $product->isCurrentlyPublished()) {
            $issues[] = 'product-unavailable';
        } elseif ($product->vendor_id !== null && bccomp((string) $this->variant->price, '0', 2) <= 0) {
            $issues[] = 'variant-inactive';
        }

        // Cross-tenant check (Principle I)
        if (
            (int) $this->variant->tenant_id !== (int) $this->tenant_id
            || ($this->variant->product !== null
                && (int) $this->variant->product->tenant_id !== (int) $this->tenant_id)
        ) {
            $issues[] = 'product-cross-tenant';
        }

        return $issues;
    }
}
