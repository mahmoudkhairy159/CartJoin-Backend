<?php

declare(strict_types=1);

namespace Modules\Order\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Order\App\Filters\OrderItemFilter;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;

class OrderItem extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'order_items';

    protected $fillable = [
        'order_id',
        'tenant_id',
        'variant_id',
        'flash_sale_product_id',
        'product_id',
        'vendor_id',
        'product_name',
        'variant_name',
        'sku',
        'unit_price',
        'unit_discount',
        'tax_amount',
        'quantity',
        'line_total',
        'checkout_price_snapshot',
        'loyalty_catalog_snapshot',
        'price_list_snapshot',
        'checkout_base_total',
        'checkout_line_discount',
        'checkout_tax_total',
        'coupon_discount',
        'tenant_coupon_funding',
        'tenant_price_list_funding',
        'image_url',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'unit_discount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'quantity' => 'integer',
        'line_total' => 'decimal:2',
        'checkout_price_snapshot' => 'array',
        'loyalty_catalog_snapshot' => 'array',
        'price_list_snapshot' => 'array',
        'checkout_base_total' => 'decimal:2',
        'checkout_line_discount' => 'decimal:2',
        'checkout_tax_total' => 'decimal:2',
        'coupon_discount' => 'decimal:2',
        'tenant_coupon_funding' => 'decimal:2',
        'tenant_price_list_funding' => 'decimal:2',
    ];

    protected $hidden = ['price_list_snapshot', 'tenant_price_list_funding'];

    public function modelFilter(): string
    {
        return $this->provideFilter(OrderItemFilter::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /**
     * Soft reference to the purchased product (no FK constraint ? the snapshot
     * must survive product deletion).
     *
     * This is the canonical hop for vendor-ownership derivation
     * (`order_items.product_id ? products.vendor_id`, per the module doc ?4).
     * Prefer it over `variant.product`: `variant_id` is nullable, so an item
     * whose variant row was removed would silently drop out of a
     * variant-based ownership check while still belonging to the vendor.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
