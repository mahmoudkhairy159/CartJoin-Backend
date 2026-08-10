<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Filters\ShipmentFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;

class Shipment extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'shipments';

    protected $fillable = [
        'tenant_id',
        'order_id',
        'vendor_id',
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
        'status' => ShipmentStatus::class,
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

    /**
     * Soft reference to the order (no FK at the DB level by design).
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /**
     * Vendor that created this shipment, when applicable (vendor-admin
     * fulfilling their own sub-orders). Soft reference — preserves history
     * if a vendor is deleted.
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    /**
     * Soft reference to the chosen shipping method.
     */
    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class, 'shipping_method_id');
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
