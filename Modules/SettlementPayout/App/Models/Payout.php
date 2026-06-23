<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\SettlementPayout\App\Filters\PayoutFilter;
use Modules\Tenant\App\Models\Tenant;

class Payout extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'payouts';

    protected $fillable = [
        'tenant_id',
        'vendor_id',
        'settlement_id',
        'amount',
        'currency_id',
        'provider',
        'provider_reference',
        'status',
        'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PayoutFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PayoutEvent::class, 'payout_id');
    }
}
