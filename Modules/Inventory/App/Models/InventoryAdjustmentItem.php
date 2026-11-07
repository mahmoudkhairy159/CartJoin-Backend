<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Product\App\Models\ProductVariant;
use Modules\Inventory\App\Filters\InventoryAdjustmentItemFilter;

class InventoryAdjustmentItem extends Model
{
    use Filterable,
        HasFactory;

    public $timestamps = false;

    protected $table = 'inventory_adjustment_items';

    protected $fillable = [
        'adjustment_id',
        'variant_id',
        'quantity_before',
        'quantity_change',
        'quantity_after',
    ];

    protected $casts = [
        'quantity_before' => 'integer',
        'quantity_change' => 'integer',
        'quantity_after' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(InventoryAdjustmentItemFilter::class);
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(InventoryAdjustment::class, 'adjustment_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }
}
