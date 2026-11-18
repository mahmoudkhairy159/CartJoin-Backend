<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\Shipping\App\Enums\ShipmentStatus;

final class ShippingWebhookReceipt extends Model
{
    use BelongsToCurrentTenant,ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'provider_id', 'shipment_id', 'event_key', 'payload_hash', 'status', 'occurred_at'];

    protected $casts = ['status' => ShipmentStatus::class, 'occurred_at' => 'datetime'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \DomainException('Carrier evidence is immutable.'));
        self::deleting(fn () => throw new \DomainException('Carrier evidence is retained.'));
    }
}
