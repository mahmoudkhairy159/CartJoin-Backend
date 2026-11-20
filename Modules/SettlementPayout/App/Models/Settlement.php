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
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Exceptions\ImmutableSettlementException;
use Modules\SettlementPayout\App\Filters\SettlementFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;

class Settlement extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'settlements';

    protected $fillable = [
        'tenant_id',
        'vendor_id',
        'settlement_number',
        'currency_id',
        'period_start',
        'period_end',
        'gross_amount',
        'commission_amount',
        'net_amount',
        'carry_forward_amount',
        'status',
        'settings_snapshot',
        'calculation_hash',
        'closed_at',
        'approved_at',
        'disputed_at',
        'paid_at',
        'approval_note',
        'dispute_reason',
        'failure_reason',
        'approved_by_id',
        'approved_by_type',
        'disputed_by_id',
        'disputed_by_type',
    ];

    protected $casts = [
        'period_start' => 'datetime',
        'period_end' => 'datetime',
        'gross_amount' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'carry_forward_amount' => 'decimal:2',
        'status' => SettlementStatus::class,
        'settings_snapshot' => 'array',
        'closed_at' => 'datetime',
        'approved_at' => 'datetime',
        'disputed_at' => 'datetime',
        'paid_at' => 'datetime',
        'balance_rolled_forward_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        self::updating(function (self $statement): void {
            $persisted = self::query()->where('tenant_id', $statement->getRawOriginal('tenant_id'))
                ->whereKey($statement->getKey())->lockForUpdate()->first();
            abort_if($persisted === null, 404);
            if (! $persisted->linesAreImmutable()) {
                return;
            }
            $frozen = ['tenant_id', 'vendor_id', 'currency_id', 'settlement_number', 'period_start', 'period_end',
                'gross_amount', 'commission_amount', 'net_amount', 'carry_forward_amount', 'calculation_hash',
                'settings_snapshot', 'closed_at'];
            if ($persisted->balance_rolled_forward_at !== null) {
                array_push($frozen, 'balance_rolled_forward_at', 'balance_rolled_forward_by_id', 'balance_roll_forward_reason');
            }
            if ($statement->isDirty($frozen) || in_array($statement->status, [SettlementStatus::GENERATING, SettlementStatus::FAILED], true)
                || ($persisted->status === SettlementStatus::PAID && $statement->status !== SettlementStatus::PAID)) {
                throw new ImmutableSettlementException;
            }
        });
        self::deleting(function (self $statement): void {
            $persisted = self::query()->where('tenant_id', $statement->getRawOriginal('tenant_id'))
                ->whereKey($statement->getKey())->lockForUpdate()->first();
            abort_if($persisted === null, 404);
            if ($persisted->linesAreImmutable()) {
                throw new ImmutableSettlementException;
            }
        });
    }

    public function balanceToCarry(): string
    {
        return (string) ($this->balance_rolled_forward_at === null ? $this->carry_forward_amount : $this->net_amount);
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(SettlementFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /**
     * The vendor this statement settles. A vendor is a global record — the
     * relationship row that scopes it to a tenant is `tenant_vendors`, not
     * this one — so reading it here carries no cross-tenant risk.
     * Display name is translatable: eager-load `vendor.translations`.
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SettlementLine::class, 'settlement_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class, 'settlement_id');
    }

    public function approvedBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function disputedBy(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Whether the statement's lines are immutable (REQ-058-007).
     */
    public function linesAreImmutable(): bool
    {
        return $this->closed_at !== null || $this->status === SettlementStatus::DISPUTED
            || in_array($this->status?->value, SettlementStatus::immutable(), true);
    }
}
