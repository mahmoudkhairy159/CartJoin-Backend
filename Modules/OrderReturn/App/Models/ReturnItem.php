<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Order\App\Models\OrderItem;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\VendorReturnRecommendation;
use Modules\OrderReturn\App\Filters\ReturnItemFilter;
use Modules\Product\App\Models\ProductVariant;

class ReturnItem extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'return_items';

    protected $fillable = [
        'return_request_id',
        'order_item_id',
        'variant_id',
        'quantity_requested',
        'quantity_received',
        'condition',
        'restock',
        'vendor_recommendation',
        'inspection_notes',
        'inspected_at',
        'restocked_at',
        'quantity_to_restock',
        'restock_location_id',
    ];

    protected $casts = [
        'quantity_requested' => 'integer',
        'quantity_received' => 'integer',
        'condition' => ReturnItemCondition::class,
        'restock' => 'boolean',
        'vendor_recommendation' => VendorReturnRecommendation::class,
        'inspected_at' => 'datetime',
        'restocked_at' => 'datetime',
        'quantity_to_restock' => 'integer',
        'restock_location_id' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ReturnItemFilter::class);
    }

    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class, 'return_request_id');
    }

    /**
     * Soft reference to the purchased line. This is the hop vendor ownership
     * is derived through (`order_items.product_id → products.vendor_id`).
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /**
     * Whether this line may go back on the shelf: inspected as new/good,
     * flagged for restock, actually received, and not already restocked
     * (REQ-053-004).
     */
    public function isRestockable(): bool
    {
        return $this->restockQuantity() > 0
            && $this->restocked_at === null
            && $this->variant_id !== null;
    }

    public function restockQuantity(): int
    {
        // Old returns recorded one disposition for the whole line.
        return $this->quantity_to_restock
            ?? ($this->condition->isRestockable() && $this->restock ? $this->quantity_received : 0);
    }

    public function stockDisposition(): string
    {
        return match (true) {
            $this->restocked_at !== null => 'restocked',
            $this->isRestockable() => 'pending',
            default => 'not_restocked',
        };
    }
}
