<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use DateTimeInterface;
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

    protected $attributes = ['destination_generation' => 1, 'secret_version' => 1, 'verification_required' => 0];

    protected $hidden = ['secret', 'previous_secret'];

    protected $fillable = [
        'tenant_id',
        'name',
        'verification_required',
        'verified_generation',
        'verified_at',
        'url',
        'url_origin',
        'removed_at',
        'destination_generation',
        'secret',
        'secret_version',
        'previous_secret',
        'previous_secret_expires_at',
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
        'verification_required' => 'integer',
        'verified_generation' => 'integer',
        'verified_at' => 'immutable_datetime',
        'removed_at' => 'immutable_datetime',
        'destination_generation' => 'integer',
        'secret' => 'encrypted',
        'secret_version' => 'integer',
        'previous_secret' => 'encrypted',
        'previous_secret_expires_at' => 'immutable_datetime',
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

    public function hasSecretOverlap(DateTimeInterface $at): bool
    {
        return $this->previous_secret_expires_at?->gt($at) ?? false;
    }

    public function canRunTest(): bool
    {
        return $this->blocked_at === null && $this->removed_at === null;
    }

    public function canActivate(): bool
    {
        return $this->verification_required === 0 || $this->verified_generation === $this->destination_generation;
    }

    public function isDeliverable(): bool
    {
        return (int) $this->is_active === 1 && $this->canRunTest() && $this->canActivate();
    }
}
