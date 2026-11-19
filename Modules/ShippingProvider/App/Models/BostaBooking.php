<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;

final class BostaBooking extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = [
        'tenant_id', 'shipment_id', 'provider_id', 'binding_id', 'actor_id', 'reference', 'district_id',
        'parcel_size', 'seal_fingerprint', 'cod_due', 'status', 'delivery_id', 'tracking_number', 'label_path',
        'label_attempts', 'label_attempted_at', 'is_test',
    ];

    protected $casts = [
        'status' => BostaBookingStatus::class,
        'cod_due' => 'decimal:2',
        'label_attempted_at' => 'immutable_datetime',
        'is_test' => 'boolean',
    ];
}
