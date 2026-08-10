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
use Modules\Wallet\App\Enums\WalletAdjustmentDirection;
use Modules\Wallet\App\Enums\WalletAdjustmentStatus;
use Modules\Wallet\App\Filters\WalletAdjustmentRequestFilter;

/**
 * WalletAdjustmentRequest — maker-checker manual adjustment (T027).
 *
 * Command fields (direction, amount, currency, account, payload_hash) are
 * immutable after creation; only lifecycle/status/decision fields mutate.
 */
class WalletAdjustmentRequest extends Model
{
    use BelongsToCurrentTenant;
    use Filterable;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'wallet_adjustment_requests';

    protected $fillable = [
        'public_id',
        'tenant_id',
        'wallet_account_id',
        'currency_id',
        'direction',
        'amount',
        'status',
        'reason_code',
        'note',
        'evidence_path',
        'idempotency_key',
        'payload_hash',
        'requested_by_type',
        'requested_by_id',
        'decided_by_type',
        'decided_by_id',
        'decision_note',
        'ledger_entry_id',
        'requested_at',
        'decided_at',
        'posted_at',
        'expires_at',
        'failed_at',
        'failure_code',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'direction' => WalletAdjustmentDirection::class,
        'status' => WalletAdjustmentStatus::class,
        'requested_at' => 'datetime',
        'decided_at' => 'datetime',
        'posted_at' => 'datetime',
        'expires_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(WalletAdjustmentRequestFilter::class);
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

    public function ledgerEntry(): BelongsTo
    {
        return $this->belongsTo(WalletLedgerEntry::class, 'ledger_entry_id');
    }

    public function requestedBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function decidedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
