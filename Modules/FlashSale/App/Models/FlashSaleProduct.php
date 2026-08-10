<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\FlashSale\App\Filters\FlashSaleProductFilter;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;

class FlashSaleProduct extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    public $timestamps = false;

    protected $table = 'flash_sale_products';

    protected $fillable = [
        'flash_sale_id',
        'tenant_id',
        'variant_id',
        'sale_price',
        'stock_limit',
        'sold_count',
        'is_active',
    ];

    protected $casts = [
        'sale_price' => 'decimal:2',
        'stock_limit' => 'integer',
        'sold_count' => 'integer',
        'is_active' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(FlashSaleProductFilter::class);
    }

    public function flashSale(): BelongsTo
    {
        return $this->belongsTo(FlashSale::class, 'flash_sale_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
