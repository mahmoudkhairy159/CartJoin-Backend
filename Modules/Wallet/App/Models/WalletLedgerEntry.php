<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Filters\WalletLedgerEntryFilter;

/**
 * WalletLedgerEntry ? immutable posted value event (T026).
 *
 * Append-only: UPDATED_AT is null and update/delete are blocked in booted().
 */
class WalletLedgerEntry extends Model
{
    use BelongsToCurrentTenant;
    use Filterable;
    use HasFactory;
    use ImmutableTenantAssignment;

    public const UPDATED_AT = null;

    protected $table = 'wallet_ledger_entries';

    protected $fillable = [
        'public_id',
        'tenant_id',
        'wallet_account_id',
        'currency_id',
        'entry_type',
        'amount',
        'balance_before',
        'balance_after',
        'idempotency_key',
        'source_event_key',
        'payload_hash',
        'source_type',
        'source_id',
        'source_line_key',
        'reversal_of_entry_id',
        'actor_type',
        'actor_id',
        'reason_code',
        'description',
        'metadata',
        'correlation_id',
        'effective_at',
        'created_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance_before' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'entry_type' => WalletLedgerEntryType::class,
        'metadata' => 'array',
        'effective_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(WalletLedgerEntryFilter::class);
    }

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

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_entry_id');
    }

    /**
     * Immutability guards: block update/delete through Eloquent workflows.
     */
    protected static function booted(): void
    {
        static::updating(function (self $entry): never {
            throw new \LogicException(
                'Wallet ledger entry ['.$entry->id.'] is immutable and cannot be updated.'
            );
        });

        static::deleting(function (self $entry): never {
            throw new \LogicException(
                'Wallet ledger entry ['.$entry->id.'] is immutable and cannot be deleted.'
            );
        });
    }
}
