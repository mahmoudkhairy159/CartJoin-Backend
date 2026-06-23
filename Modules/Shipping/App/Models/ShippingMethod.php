<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Shipping\App\Filters\ShippingMethodFilter;
use Modules\Tenant\App\Models\Tenant;

class ShippingMethod extends Model
{
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'shipping_methods';

    protected $fillable = [
        'tenant_id',
        'shipping_zone_id',
        'name',
        'type',
        'is_active',
        'sort_order',
        'estimated_days',
        'carrier',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'estimated_days' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ShippingMethodFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function shippingZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'shipping_zone_id');
    }

    public function rates(): HasMany
    {
        return $this->hasMany(ShippingRate::class, 'shipping_method_id');
    }
}
