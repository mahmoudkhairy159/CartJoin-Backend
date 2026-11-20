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

    public const int CARRIER_CANCELLED = 48;

    protected $fillable = [
        'tenant_id', 'return_id', 'order_id', 'outbound_booking_id', 'binding_id', 'actor_id',
        'reference', 'status', 'delivery_id', 'tracking_number', 'return_shipment_id', 'submitted_at', 'receipt_revision',
    ];

    protected $attributes = ['receipt_revision' => 1];

    protected $casts = [
        'status' => BostaBookingStatus::class,
        'submitted_at' => 'immutable_datetime',
        'receipt_revision' => 'integer',
    ];

    public function hasUnresolvedPickup(): bool
    {
        return $this->return_shipment_id === null && $this->status !== BostaBookingStatus::CLOSED
            && ($this->status === BostaBookingStatus::QUEUED || $this->submitted_at !== null);
    }

    public function mayWithdraw(): bool
    {
        return $this->submitted_at === null && $this->return_shipment_id === null
            && in_array($this->status, [BostaBookingStatus::QUEUED, BostaBookingStatus::REVIEW], true);
    }
}
