<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Webhook\App\Enums\WebhookAttemptTrigger;

class TenantWebhookDeliveryAttempt extends Model
{
    use HasFactory;

    protected $table = 'tenant_webhook_delivery_attempts';

    protected $fillable = [
        'tenant_id', 'tenant_webhook_delivery_id', 'attempt_number', 'trigger',
        'requested_by_type', 'requested_by_id', 'http_status_code', 'response_body',
        'duration_ms', 'failure_code', 'response_size',
        'error', 'started_at', 'completed_at', 'destination_origin', 'replay_request_id', 'signed_at', 'signing_key_version',
    ];

    protected $casts = [
        'duration_ms' => 'integer',
        'response_size' => 'integer',
        'attempt_number' => 'integer',
        'trigger' => WebhookAttemptTrigger::class,
        'http_status_code' => 'integer',
        'signed_at' => 'immutable_datetime',
        'signing_key_version' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function replayRequest(): BelongsTo
    {
        return $this->belongsTo(TenantWebhookReplayRequest::class, 'replay_request_id');
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(TenantWebhookDelivery::class, 'tenant_webhook_delivery_id');
    }
}
