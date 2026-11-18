<?php

declare(strict_types=1);

namespace Modules\Order\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\Order\App\Enums\OrderStatusCode;

final class OrderFulfillmentReceipt extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'order_id', 'target_status', 'manifest_reference', 'manifest_revision',
        'proof_hash', 'items_hash', 'quantity_snapshot', 'event_snapshot', 'is_test', 'occurred_at', 'recorded_at'];

    protected $hidden = ['proof_hash', 'items_hash', 'quantity_snapshot', 'event_snapshot'];

    protected $casts = ['target_status' => OrderStatusCode::class, 'quantity_snapshot' => 'array', 'event_snapshot' => 'array',
        'is_test' => 'boolean', 'occurred_at' => 'immutable_datetime', 'recorded_at' => 'immutable_datetime'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \DomainException('Fulfillment receipts are immutable.'));
        self::deleting(fn () => throw new \DomainException('Fulfillment receipts are retained.'));
    }
}
