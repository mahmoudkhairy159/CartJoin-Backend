<?php

declare(strict_types=1);

namespace Modules\Tax\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tax\App\Filters\TaxRateFilter;
use Modules\Tenant\App\Models\Tenant;

class TaxRate extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'tax_rates';

    protected $fillable = [
        'tenant_id',
        'tax_zone_id',
        'tax_class_id',
        'name',
        'rate',
        'is_compound',
        'priority',
    ];

    protected $casts = [
        'rate' => 'decimal:4',
        'is_compound' => 'boolean',
        'priority' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(TaxRateFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function taxZone(): BelongsTo
    {
        return $this->belongsTo(TaxZone::class, 'tax_zone_id');
    }
}
