<?php

declare(strict_types=1);

namespace Modules\StoreCreditWallet\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\StoreCreditWallet\App\Filters\WalletHoldFilter;
use Modules\Tenant\App\Models\Tenant;

class WalletHold extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'wallet_holds';

    protected $fillable = [
        'tenant_id',
        'wallet_account_id',
        'amount',
        'reference_id',
        'reference_type',
        'status',
        'expires_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'expires_at' => 'datetime',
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

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
