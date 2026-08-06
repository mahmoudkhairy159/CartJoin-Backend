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
        'error', 'started_at', 'completed_at',
    ];

    protected $casts = [
        'attempt_number' => 'integer',
        'trigger' => WebhookAttemptTrigger::class,
        'http_status_code' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(TenantWebhookDelivery::class, 'tenant_webhook_delivery_id');
    }
}
