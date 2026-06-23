<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Pricing\App\Filters\ProductPriceFilter;
use Modules\Tenant\App\Models\Tenant;

class ProductPrice extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'product_prices';

    protected $fillable = [
        'variant_id',
        'tenant_id',
        'type',
        'price',
        'min_quantity',
        'start_at',
        'end_at',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'min_quantity' => 'integer',
        'start_at' => 'datetime',
        'end_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ProductPriceFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
