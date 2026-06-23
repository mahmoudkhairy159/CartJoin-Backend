<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\SettlementPayout\App\Filters\SettlementFilter;
use Modules\Tenant\App\Models\Tenant;

class Settlement extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'settlements';

    protected $fillable = [
        'tenant_id',
        'vendor_id',
        'period_start',
        'period_end',
        'gross_amount',
        'commission_amount',
        'net_amount',
        'status',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'gross_amount' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'net_amount' => 'decimal:2',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(SettlementFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SettlementLine::class, 'settlement_id');
    }
}
