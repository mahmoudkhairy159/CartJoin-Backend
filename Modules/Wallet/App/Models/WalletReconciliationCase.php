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
use Modules\Tenant\App\Models\Tenant;
use Modules\Wallet\App\Enums\WalletReconciliationCaseType;
use Modules\Wallet\App\Enums\WalletReconciliationSeverity;
use Modules\Wallet\App\Enums\WalletReconciliationStatus;
use Modules\Wallet\App\Filters\WalletReconciliationCaseFilter;

/**
 * WalletReconciliationCase — mismatch/recovery investigation (T028).
 */
class WalletReconciliationCase extends Model
{
    use BelongsToCurrentTenant;
    use Filterable;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'wallet_reconciliation_cases';

    protected $fillable = [
        'public_id',
        'tenant_id',
        'wallet_account_id',
        'case_type',
        'severity',
        'status',
        'deduplication_key',
        'revision',
        'evidence_hash',
        'expected_amount',
        'actual_amount',
        'difference_amount',
        'evidence',
        'assigned_to_type',
        'assigned_to_id',
        'resolution_note',
        'compensating_ledger_entry_id',
        'detected_at',
        'last_detected_at',
        'resolved_at',
    ];

    protected $casts = [
        'case_type' => WalletReconciliationCaseType::class,
        'severity' => WalletReconciliationSeverity::class,
        'status' => WalletReconciliationStatus::class,
        'expected_amount' => 'decimal:2',
        'actual_amount' => 'decimal:2',
        'difference_amount' => 'decimal:2',
        'evidence' => 'array',
        'detected_at' => 'datetime',
        'last_detected_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(WalletReconciliationCaseFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function walletAccount(): BelongsTo
    {
        return $this->belongsTo(WalletAccount::class, 'wallet_account_id');
    }

    public function compensatingLedgerEntry(): BelongsTo
    {
        return $this->belongsTo(WalletLedgerEntry::class, 'compensating_ledger_entry_id');
    }

    public function assignedTo(): MorphTo
    {
        return $this->morphTo();
    }
}
