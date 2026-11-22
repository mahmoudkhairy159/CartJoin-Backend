<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Tenant\App\Models\Tenant;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Filters\TenantWebhookDeliveryFilter;
use Modules\Webhook\App\Support\WebhookEventCatalog;

class TenantWebhookDelivery extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'tenant_webhook_deliveries';

    protected $fillable = [
        'tenant_id',
        'public_id',
        'tenant_webhook_id',
        'event_key',
        'event_type',
        'schema_version',
        'occurred_at',
        'payload',
        'payload_body',
        'signature_timestamp',
        'status',
        'http_status_code',
        'response_body',
        'last_error',
        'attempt_count',
        'manual_replay_count',
        'next_retry_at',
        'first_attempted_at',
        'delivered_at',
        'exhausted_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'status' => TenantWebhookDeliveryStatus::class,
        'schema_version' => 'integer',
        'occurred_at' => 'datetime',
        'signature_timestamp' => 'integer',
        'http_status_code' => 'integer',
        'attempt_count' => 'integer',
        'manual_replay_count' => 'integer',
        'next_retry_at' => 'datetime',
        'first_attempted_at' => 'datetime',
        'delivered_at' => 'datetime',
        'exhausted_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(TenantWebhookDeliveryFilter::class);
    }

    public function isRetiredReviewPublication(): bool
    {
        return $this->event_type === WebhookEventCatalog::REVIEW_PUBLISHED
            && $this->schema_version < WebhookEventCatalog::REVIEW_PUBLICATION_VERSION;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(TenantWebhook::class, 'tenant_webhook_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TenantWebhookDeliveryAttempt::class, 'tenant_webhook_delivery_id');
    }
}
