<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Filters\WalletHoldFilter;

/**
 * WalletHold ? time-limited checkout reservation (T026).
 */
class WalletHold extends Model
{
    use BelongsToCurrentTenant;
    use Filterable;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'wallet_holds';

    protected $fillable = [
        'public_id',
        'tenant_id',
        'wallet_account_id',
        'currency_id',
        'amount',
        'status',
        'idempotency_key',
        'source_event_key',
        'payload_hash',
        'cart_id',
        'order_id',
        'payment_attempt_key',
        'captured_ledger_entry_id',
        'expires_at',
        'captured_at',
        'released_at',
        'expired_at',
        'release_reason',
        'metadata',
        'correlation_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'status' => WalletHoldStatus::class,
        'expires_at' => 'datetime',
        'captured_at' => 'datetime',
        'released_at' => 'datetime',
        'expired_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(WalletHoldFilter::class);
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

    public function capturedLedgerEntry(): BelongsTo
    {
        return $this->belongsTo(WalletLedgerEntry::class, 'captured_ledger_entry_id');
    }
}
