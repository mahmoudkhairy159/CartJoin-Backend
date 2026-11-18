<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\Shipping\App\Enums\FulfillmentActorType;
use Modules\Shipping\App\Enums\ShipmentEvidenceSource;
use Modules\Shipping\App\Enums\ShipmentStatus;

final class ShipmentFulfillmentEvidence extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $table = 'shipment_fulfillment_evidence';

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'order_id', 'shipment_id', 'source', 'source_reference', 'source_key',
        'payload_hash', 'status', 'is_test', 'actor_type', 'actor_id', 'occurred_at', 'recorded_at', 'explanation'];

    protected $casts = ['source' => ShipmentEvidenceSource::class, 'status' => ShipmentStatus::class,
        'is_test' => 'boolean', 'actor_type' => FulfillmentActorType::class, 'occurred_at' => 'immutable_datetime',
        'recorded_at' => 'immutable_datetime'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \DomainException('Shipment evidence is immutable.'));
        self::deleting(fn () => throw new \DomainException('Shipment evidence is retained.'));
    }
}
