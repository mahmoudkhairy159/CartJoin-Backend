<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\Wishlist\App\Filters\WishlistItemFilter;

class WishlistItem extends Model
{
    use BelongsToCurrentTenant;
    use Filterable;

    public $timestamps = false;

    public const CREATED_AT = 'added_at';

    protected $table = 'wishlist_items';

    protected $fillable = [
        'wishlist_id',
        'tenant_id',
        'variant_id',
        'added_at',
    ];

    protected $casts = [
        'added_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(WishlistItemFilter::class);
    }

    public function wishlist(): BelongsTo
    {
        return $this->belongsTo(Wishlist::class, 'wishlist_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Soft reference to the product variant (no FK — deleted variants survive).
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /**
     * A saved item is "available" iff the variant exists, is active, its
     * product exists and is ACTIVE, and both the variant and its product
     * belong to the same tenant as this wishlist item (Constitution Principle I).
     * Eager-load `variant.product` to avoid N+1.
     * Stock-level and vendor-suspension gating are layered in later.
     *
     * Note: product activeness is `products.status` (a ProductStatus enum) —
     * there is no `products.is_active` column.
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
}
