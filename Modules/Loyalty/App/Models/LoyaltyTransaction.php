<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Filters\LoyaltyTransactionFilter;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyTransaction extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    public const UPDATED_AT = null;

    protected $table = 'loyalty_transactions';

    protected $fillable = [
        'tenant_id',
        'public_id',
        'loyalty_account_id',
        'program_version_id',
        'type',
        'points',
        'balance_before',
        'balance_after',
        'idempotency_key',
        'source_event_key',
        'reversal_of_transaction_id',
        'reference_type',
        'reference_id',
        'actor_type',
        'actor_id',
        'effective_at',
        'calculation_snapshot',
        'metadata',
        'expires_at',
        'notes',
    ];

    protected $casts = [
        'type' => LoyaltyTransactionType::class,
        'points' => 'integer',
        'balance_before' => 'integer',
        'balance_after' => 'integer',
        'effective_at' => 'datetime',
        'expires_at' => 'datetime',
        'calculation_snapshot' => 'array',
        'metadata' => 'array',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(LoyaltyTransactionFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function loyaltyAccount(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'loyalty_account_id');
    }

    public function programVersion(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgramVersion::class, 'program_version_id');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_transaction_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Loyalty ledger entries are immutable.'));
        static::deleting(fn () => throw new \LogicException('Loyalty ledger entries are immutable.'));
    }
}
