<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;

class TenantWebhookReplayRequest extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = [
        'tenant_id', 'tenant_webhook_delivery_id', 'public_id', 'idempotency_hash',
        'status', 'requested_by_type', 'requested_by_id', 'next_dispatch_at', 'error',
    ];

    protected $casts = [
        'status' => TenantWebhookDeliveryStatus::class,
        'next_dispatch_at' => 'datetime',
    ];
}
