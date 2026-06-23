<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Loyalty\App\Filters\LoyaltyTransactionFilter;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyTransaction extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'loyalty_transactions';

    protected $fillable = [
        'tenant_id',
        'loyalty_account_id',
        'type',
        'points',
        'balance_after',
        'reference_type',
        'reference_id',
        'expires_at',
        'notes',
    ];

    protected $casts = [
        'points' => 'integer',
        'balance_after' => 'integer',
        'expires_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(LoyaltyTransactionFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function loyaltyAccount(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'loyalty_account_id');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
