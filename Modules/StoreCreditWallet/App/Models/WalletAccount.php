<?php

declare(strict_types=1);

namespace Modules\StoreCreditWallet\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\StoreCreditWallet\App\Filters\WalletAccountFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class WalletAccount extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'wallet_accounts';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'currency_id',
        'balance',
        'status',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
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

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(WalletLedgerEntry::class, 'wallet_account_id');
    }

    public function holds(): HasMany
    {
        return $this->hasMany(WalletHold::class, 'wallet_account_id');
    }
}
