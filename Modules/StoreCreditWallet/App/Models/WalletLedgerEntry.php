<?php

declare(strict_types=1);

namespace Modules\StoreCreditWallet\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\StoreCreditWallet\App\Filters\WalletLedgerEntryFilter;
use Modules\Tenant\App\Models\Tenant;

class WalletLedgerEntry extends Model
{
    use Filterable,
        HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'wallet_ledger_entries';

    protected $fillable = [
        'tenant_id',
        'wallet_account_id',
        'type',
        'amount',
        'balance_after',
        'source_id',
        'source_type',
        'description',
        'created_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance_after' => 'decimal:2',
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

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
