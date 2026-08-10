<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\Wallet\App\Enums\WalletAuditOutcome;

/**
 * WalletAuditEvent — append-only durable evidence (T028).
 */
class WalletAuditEvent extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;
    use ImmutableTenantAssignment;

    public const UPDATED_AT = null;

    protected $table = 'wallet_audit_events';

    protected $fillable = [
        'public_id',
        'tenant_id',
        'wallet_account_id',
        'actor_guard',
        'actor_type',
        'actor_id',
        'action',
        'outcome',
        'target_type',
        'target_public_id',
        'amount',
        'currency_id',
        'source_event_key',
        'idempotency_key',
        'correlation_id',
        'before_status',
        'after_status',
        'reason_code',
        'failure_code',
        'evidence',
        'occurred_at',
    ];

    protected $casts = [
        'outcome' => WalletAuditOutcome::class,
        'amount' => 'decimal:2',
        'evidence' => 'array',
        'occurred_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function walletAccount(): BelongsTo
    {
        return $this->belongsTo(WalletAccount::class, 'wallet_account_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new \LogicException('Wallet audit events are immutable.'));
        static::deleting(fn (): never => throw new \LogicException('Wallet audit events are immutable.'));
    }
}
