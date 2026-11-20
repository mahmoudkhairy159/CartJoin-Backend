<?php

declare(strict_types=1);

namespace Modules\Payment\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Payment\App\Filters\PaymentEventFilter;
use Modules\Tenant\App\Models\Tenant;

class PaymentEvent extends Model
{
    use Filterable,
        HasFactory, MassPrunable;

    public const UPDATED_AT = null;

    protected $table = 'payment_events';

    protected $fillable = [
        'tenant_id',
        'provider',
        'event_type',
        'provider_event_id',
        'payload',
        'processed',
        'processed_at',
        'idempotency_key',
        'retry_attempts',
        'last_retry_at',
        'created_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'processed_at' => 'datetime',
        'created_at' => 'datetime',
        'last_retry_at' => 'datetime',
    ];

    public function prunable(): Builder
    {
        return self::query()->whereNull('tenant_id')->where('processed', 0)
            ->where('idempotency_key', 'like', 'orphan:%')
            ->where('created_at', '<', now()->subDays((int) config('payment.orphan_retention_days', 7)));
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(PaymentEventFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
