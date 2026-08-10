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
use Modules\Webhook\App\Filters\TenantWebhookFilter;

class TenantWebhook extends Model
{
    use BelongsToCurrentTenant;
    use Filterable, HasFactory;

    protected $table = 'tenant_webhooks';

    protected $fillable = [
        'tenant_id',
        'url',
        'secret',
        'events',
        'is_active',
        'last_triggered_at',
        'last_status_code',
        'failure_started_at',
        'consecutive_failures',
        'disabled_at',
        'blocked_at',
        'blocked_by_admin_id',
        'block_reason',
        'secret_last_rotated_at',
    ];

    protected $casts = [
        'events' => 'array',
        'secret' => 'encrypted',
        'is_active' => 'integer',
        'failure_started_at' => 'datetime',
        'consecutive_failures' => 'integer',
        'disabled_at' => 'datetime',
        'blocked_at' => 'datetime',
        'secret_last_rotated_at' => 'datetime',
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

    public function isDeliverable(): bool
    {
        return (int) $this->is_active === 1 && $this->blocked_at === null;
    }
}
