<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\SettlementPayout\App\Enums\PayoutEventProcessingStatus;
use Modules\SettlementPayout\App\Enums\PayoutEventType;
use Modules\SettlementPayout\App\Filters\PayoutEventFilter;
use Modules\Tenant\App\Models\Tenant;

/**
 * Append-only transition evidence. UPDATED_AT is intentionally null ? events
 * are never modified after creation (REQ-058-015).
 */
class PayoutEvent extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    public const UPDATED_AT = null;

    protected $table = 'payout_events';

    protected $fillable = [
        'tenant_id',
        'payout_id',
        'event_type',
        'occurred_at',
        'payload',
        'processing_status',
        'processed_at',
        'failure_message',
        'idempotency_key',
        'created_at',
    ];

    protected $casts = [
        'event_type' => PayoutEventType::class,
        'occurred_at' => 'datetime',
        'payload' => 'array',
        'processing_status' => PayoutEventProcessingStatus::class,
        'processed_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Payout events are immutable.'));
        self::deleting(fn () => throw new \LogicException('Payout events are immutable.'));
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(PayoutEventFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(Payout::class, 'payout_id');
    }
}
