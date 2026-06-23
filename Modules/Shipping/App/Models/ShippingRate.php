<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shipping\App\Filters\ShippingRateFilter;
use Modules\Tenant\App\Models\Tenant;

class ShippingRate extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'shipping_rates';

    protected $fillable = [
        'shipping_method_id',
        'tenant_id',
        'min_order_amount',
        'max_order_amount',
        'min_weight',
        'max_weight',
        'rate',
        'is_free',
    ];

    protected $casts = [
        'min_order_amount' => 'decimal:2',
        'max_order_amount' => 'decimal:2',
        'min_weight' => 'decimal:3',
        'max_weight' => 'decimal:3',
        'rate' => 'decimal:2',
        'is_free' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ShippingRateFilter::class);
    }

    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class, 'shipping_method_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
