<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\Shipping\App\Enums\FulfillmentActorType;
use Modules\Shipping\App\Enums\PackingManifestAction;

final class ShipmentFulfillmentEvent extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'order_id', 'manifest_id', 'action', 'actor_type', 'actor_id',
        'result_revision', 'idempotency_key', 'payload_hash', 'snapshot', 'message', 'occurred_at'];

    protected $casts = ['action' => PackingManifestAction::class, 'actor_type' => FulfillmentActorType::class,
        'result_revision' => 'integer', 'snapshot' => 'array', 'occurred_at' => 'immutable_datetime'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Packing receipts are immutable.'));
        self::deleting(fn () => throw new \LogicException('Packing history is retained.'));
    }
}
