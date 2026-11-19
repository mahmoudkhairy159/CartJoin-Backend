<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;

final class BostaReturnPickup extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id', 'return_id', 'order_id', 'outbound_booking_id', 'binding_id', 'actor_id',
        'reference', 'status', 'delivery_id', 'tracking_number', 'return_shipment_id', 'submitted_at',
    ];

    protected $casts = ['status' => BostaBookingStatus::class, 'submitted_at' => 'immutable_datetime'];
}
