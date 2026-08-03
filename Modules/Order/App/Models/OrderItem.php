<?php

declare(strict_types=1);

namespace Modules\Order\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Order\App\Filters\OrderItemFilter;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;

class OrderItem extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'order_items';

    protected $fillable = [
        'order_id',
        'tenant_id',
        'variant_id',
        'product_id',
        'product_name',
        'variant_name',
        'sku',
        'unit_price',
        'unit_discount',
        'tax_amount',
        'quantity',
        'line_total',
        'image_url',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'unit_discount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'quantity' => 'integer',
        'line_total' => 'decimal:2',
    ];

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
}
