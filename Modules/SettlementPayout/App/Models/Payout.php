<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Filters\PayoutFilter;
use Modules\Tenant\App\Models\Tenant;

class Payout extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'payouts';

    protected $fillable = [
        'tenant_id',
        'vendor_id',
        'settlement_id',
        'payout_number',
        'vendor_payout_account_id',
        'amount',
        'currency_id',
        'destination_snapshot',
        'idempotency_key',
        'provider',
        'provider_reference',
        'transfer_reference',
        'transferred_at',
        'proof_reference',
        'note',
        'status',
        'failure_code',
        'failure_reason',
        'paid_at',
        'processing_at',
        'held_at',
        'failed_at',
        'cancelled_at',
        'held_by_id',
        'held_by_type',
        'hold_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'destination_snapshot' => 'array',
        'transferred_at' => 'datetime',
        'status' => PayoutStatus::class,
        'paid_at' => 'datetime',
        'processing_at' => 'datetime',
        'held_at' => 'datetime',
        'failed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PayoutFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class, 'settlement_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PayoutEvent::class, 'payout_id');
    }

    public function heldBy(): MorphTo
    {
        return $this->morphTo();
    }
}
