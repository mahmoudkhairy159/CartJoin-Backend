<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\SettlementPayout\App\Filters\SettlementLineFilter;
use Modules\Tenant\App\Models\Tenant;

class SettlementLine extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'settlement_lines';

    protected $fillable = [
        'tenant_id',
        'settlement_id',
        'source_id',
        'source_type',
        'amount',
        'description',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(SettlementLineFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class, 'settlement_id');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
