<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Filters\ShipmentFilter;
use Modules\ShippingProvider\App\Models\ProviderRateQuote;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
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
        'creation_key',
        'creation_fingerprint',
    ];

    protected $casts = [
        'status' => ShipmentStatus::class,
        'verified_status' => ShipmentStatus::class,
        'verified_status_at' => 'immutable_datetime',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ShipmentFilter::class);
    }

    public function deliveryException(): HasOne
    {
        return $this->hasOne(ShipmentDeliveryException::class)->ofMany(['occurred_at' => 'max', 'id' => 'max']);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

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

    /**
     * Carrier labels purchased for this shipment. Soft reference — the rows
     * live in the ShippingProvider module and are keyed by shipment_id only.
     */
    public function labels(): HasMany
    {
        return $this->hasMany(ShipmentLabel::class, 'shipment_id');
    }

    /**
     * Carrier rate quotes recorded against this shipment. A quote is an
     * indicative price, never a charged cost.
     */
    public function rateQuotes(): HasMany
    {
        return $this->hasMany(ProviderRateQuote::class, 'shipment_id');
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }
}
