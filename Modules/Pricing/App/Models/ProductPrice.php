<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Pricing\App\Enums\ProductPriceType;
use Modules\Pricing\App\Filters\ProductPriceFilter;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;

class ProductPrice extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    public const FILES_DIRECTORY = 'product-prices';

    protected $table = 'product_prices';

    protected $fillable = [
        'variant_id',
        'tenant_id',
        'vendor_id',
        'type',
        'price',
        'min_quantity',
        'start_at',
        'end_at',
    ];

    protected $casts = [
        'type' => ProductPriceType::class,
        'price' => 'decimal:2',
        'min_quantity' => 'integer',
        'start_at' => 'datetime',
        'end_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ProductPriceFilter::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Owning vendor for vendor-admin prices; null for tenant-admin prices.
     * Dual-scoped queries on the vendor surface filter on this column.
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * Whether the row is currently within its validity window.
     * NULL start_at / end_at are treated as open-ended.
     */
    public function getIsActiveAttribute(): bool
    {
        $now = now();

        if ($this->start_at && $now->lt($this->start_at)) {
            return false;
        }

        if ($this->end_at && $now->gt($this->end_at)) {
            return false;
        }

        return true;
    }

    public function getFilesDirectory(): string
    {
        return self::FILES_DIRECTORY;
    }
}
