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
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
use Modules\Wallet\App\Filters\OrderWalletPaymentFilter;

/**
 * OrderWalletPayment — captured Wallet tender for an order (T027).
 */
class OrderWalletPayment extends Model
{
    use BelongsToCurrentTenant;
    use Filterable;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'order_wallet_payments';

    protected $fillable = [
        'public_id',
        'tenant_id',
        'user_id',
        'currency_id',
        'order_id',
        'wallet_account_id',
        'wallet_hold_id',
        'capture_ledger_entry_id',
        'status',
        'eligible_remainder',
        'wallet_amount',
        'external_amount',
        'captured_amount',
        'restored_amount',
        'wallet_allocation_version',
        'shipping_allocated_amount',
        'shipping_restored_amount',
        'idempotency_key',
        'source_event_key',
        'payload_hash',
        'captured_at',
        'released_at',
        'recovery_required_at',
        'metadata',
        'correlation_id',
    ];

    protected $casts = [
        'eligible_remainder' => 'decimal:2',
        'wallet_amount' => 'decimal:2',
        'external_amount' => 'decimal:2',
        'captured_amount' => 'decimal:2',
        'restored_amount' => 'decimal:2',
        'shipping_allocated_amount' => 'decimal:2',
        'shipping_restored_amount' => 'decimal:2',
        'status' => OrderWalletPaymentStatus::class,
        'captured_at' => 'datetime',
        'released_at' => 'datetime',
        'recovery_required_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(OrderWalletPaymentFilter::class);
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

    public function walletAccount(): BelongsTo
    {
        return $this->belongsTo(WalletAccount::class, 'wallet_account_id');
    }

    public function walletHold(): BelongsTo
    {
        return $this->belongsTo(WalletHold::class, 'wallet_hold_id');
    }

    public function captureLedgerEntry(): BelongsTo
    {
        return $this->belongsTo(WalletLedgerEntry::class, 'capture_ledger_entry_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(OrderWalletPaymentAllocation::class, 'order_wallet_payment_id');
    }
}
