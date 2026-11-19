<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Exceptions\ImmutableSettlementLineException;
use Modules\SettlementPayout\App\Filters\SettlementLineFilter;
use Modules\Tenant\App\Models\Tenant;

class SettlementLine extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'settlement_lines';

    protected $fillable = [
        'tenant_id',
        'settlement_id',
        'vendor_id',
        'currency_id',
        'source_id',
        'source_type',
        'amount',
        'line_type',
        'source_event_key',
        'effective_at',
        'original_settlement_line_id',
        'description',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'line_type' => SettlementLineType::class,
        'effective_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        self::creating(fn (self $line) => $line->guardMutable());
        self::updating(fn (self $line) => $line->guardMutable());
        self::deleting(fn (self $line) => $line->guardMutable());
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(SettlementLineFilter::class);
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

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function originalLine(): BelongsTo
    {
        return $this->belongsTo(self::class, 'original_settlement_line_id');
    }

    /**
     * Reject mutation/deletion once the parent settlement is closed or later
     * (REQ-058-007). Corrections are append-only via future settlements.
     *
     * @throws ImmutableSettlementLineException
     */
    public function guardMutable(): void
    {
        // Re-read the original parent rather than a cached relation: a line
        // loaded while generating must still become immutable at close, and
        // reparenting cannot bypass the original statement's protection.
        $tenantId = $this->exists ? $this->getRawOriginal('tenant_id') : $this->tenant_id;
        $parentId = $this->exists ? $this->getRawOriginal('settlement_id') : $this->settlement_id;
        $parent = Settlement::query()->where('tenant_id', $tenantId)->whereKey($parentId)->first();
        abort_if($parent === null, 404);
        if ($parent->linesAreImmutable()) {
            throw new ImmutableSettlementLineException($this);
        }
        $target = $this->exists && $this->isDirty('settlement_id')
            ? Settlement::query()->where('tenant_id', $this->tenant_id)->whereKey($this->settlement_id)->first() : null;
        abort_if($this->exists && $this->isDirty('settlement_id') && $target === null, 404);
        if ($target?->linesAreImmutable()) {
            throw new ImmutableSettlementLineException($this);
        }
    }
}
