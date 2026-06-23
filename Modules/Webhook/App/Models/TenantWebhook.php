<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Models;

use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Tenant\App\Models\Tenant;
use Modules\Webhook\App\Filters\TenantWebhookFilter;

class TenantWebhook extends Model
{
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'tenant_webhooks';

    protected $fillable = [
        'tenant_id',
        'url',
        'secret',
        'events',
        'is_active',
        'last_triggered_at',
        'last_status_code',
    ];

    protected $casts = [
        'events' => 'array',
        'is_active' => 'boolean',
        'last_triggered_at' => 'datetime',
        'last_status_code' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(TenantWebhookFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(TenantWebhookDelivery::class, 'tenant_webhook_id');
    }
}
