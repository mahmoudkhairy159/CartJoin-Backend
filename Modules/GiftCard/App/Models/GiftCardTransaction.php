<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Filters\GiftCardTransactionFilter;
use Modules\Tenant\App\Models\Tenant;

class GiftCardTransaction extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    public const UPDATED_AT = null;

    protected $table = 'gift_card_transactions';

    protected $fillable = [
        'tenant_id',
        'gift_card_id',
        'currency_id', 'type', 'entry_type', 'amount', 'balance_before', 'balance_after',
        'idempotency_key', 'source_event_key',
        'reference_type',
        'reference_id',
        'actor_type', 'actor_id', 'reverses_transaction_id', 'effective_at', 'metadata',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance_before' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'entry_type' => GiftCardTransactionType::class,
        'metadata' => 'array',
        'effective_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(GiftCardTransactionFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class, 'gift_card_id');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    public function reversal(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_transaction_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Gift-card ledger entries are immutable.'));
        static::deleting(fn () => throw new \LogicException('Gift-card ledger entries are immutable.'));
    }
}
