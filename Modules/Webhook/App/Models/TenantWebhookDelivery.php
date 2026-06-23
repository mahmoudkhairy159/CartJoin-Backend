<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;
use Modules\Webhook\App\Filters\TenantWebhookDeliveryFilter;

class TenantWebhookDelivery extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'tenant_webhook_deliveries';

    protected $fillable = [
        'tenant_id',
        'tenant_webhook_id',
        'event_type',
        'payload',
        'status',
        'http_status_code',
        'response_body',
        'attempt_count',
        'next_retry_at',
        'delivered_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'http_status_code' => 'integer',
        'attempt_count' => 'integer',
        'next_retry_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(TenantWebhookDeliveryFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(TenantWebhook::class, 'tenant_webhook_id');
    }
}
