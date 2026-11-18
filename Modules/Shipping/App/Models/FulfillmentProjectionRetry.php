<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class FulfillmentProjectionRetry extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $table = 'shipment_fulfillment_projection_retries';

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'order_id', 'idempotency_key', 'payload_hash', 'actor_id', 'reason', 'recorded_at', 'previous_projection'];

    protected $casts = ['previous_projection' => 'array', 'recorded_at' => 'immutable_datetime'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \DomainException('Reconciliation retry receipts are immutable.'));
        self::deleting(fn () => throw new \DomainException('Reconciliation retry receipts are retained.'));
    }
}
