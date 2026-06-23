<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Shipping\App\Filters\ShipmentFilter;
use Modules\Tenant\App\Models\Tenant;

class Shipment extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'shipments';

    protected $fillable = [
        'tenant_id',
        'order_id',
        'status',
        'carrier',
        'tracking_number',
        'tracking_url',
        'shipping_method_id',
        'shipped_at',
        'delivered_at',
        'created_by_id',
        'created_by_type',
    ];

    protected $casts = [
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ShipmentFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class, 'shipment_id');
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }
}
