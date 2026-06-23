<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Inventory\App\Filters\InventoryBalanceFilter;
use Modules\Tenant\App\Models\Tenant;

class InventoryBalance extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'inventory_balances';

    protected $fillable = [
        'tenant_id',
        'variant_id',
        'location_id',
        'on_hand',
        'reserved',
        'available',
        'low_stock_threshold',
    ];

    protected $casts = [
        'on_hand' => 'integer',
        'reserved' => 'integer',
        'available' => 'integer',
        'low_stock_threshold' => 'integer',
    ];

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
}
