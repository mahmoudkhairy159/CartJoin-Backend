<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Filters\WalletAccountFilter;

/**
 * WalletAccount ? posted/held projections for one tenant/user/currency (T026).
 *
 * Derived value: available_balance = balance - held_balance (not persisted).
 */
class WalletAccount extends Model
{
    use BelongsToCurrentTenant;
    use Filterable;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'wallet_accounts';

    protected $fillable = [
        'public_id',
        'tenant_id',
        'user_id',
        'currency_id',
        'balance',
        'held_balance',
        'status',
        'status_reason_code',
        'status_note',
        'status_changed_by_type',
        'status_changed_by_id',
        'frozen_at',
        'compliance_frozen_at',
        'tenant_frozen_at',
        'closing_at',
        'closed_at',
        'last_activity_at',
        'lock_version',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'held_balance' => 'decimal:2',
        'status' => WalletAccountStatus::class,
        'frozen_at' => 'datetime',
        'compliance_frozen_at' => 'datetime',
        'tenant_frozen_at' => 'datetime',
        'closing_at' => 'datetime',
        'closed_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'lock_version' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(WalletAccountFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(WalletLedgerEntry::class, 'wallet_account_id');
    }

    public function holds(): HasMany
    {
        return $this->hasMany(WalletHold::class, 'wallet_account_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(WalletAdjustmentRequest::class, 'wallet_account_id');
    }

    /** Derived available balance (posted minus active holds). */
    public function getAvailableBalanceAttribute(): string
    {
        return bcsub((string) $this->balance, (string) $this->held_balance, 2);
    }
}
