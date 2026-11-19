<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Modules\FlashSale\App\Enums\FlashSaleProposalStatus;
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
        'per_buyer_limit',
        'sold_count',
        'is_active',
        'archived_at',
    ];

    protected $casts = [
        'sale_price' => 'decimal:2',
        'stock_limit' => 'integer',
        'per_buyer_limit' => 'integer',
        'sold_count' => 'integer',
        'is_active' => 'boolean',
        'archived_at' => 'datetime',
        'max_markdown_per_unit' => 'decimal:2',
        'allow_stacking' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(FlashSaleProductFilter::class);
    }

    public function scopeWithCurrentVendorApproval(Builder $query): Builder
    {
        return $query->where(function (Builder $scope): void {
            $scope->whereNull('flash_sale_products.vendor_proposal_id')->orWhereExists(function (QueryBuilder $proposal): void {
                $proposal->selectRaw('1')->from('flash_sale_proposals as consent')
                    ->join('product_variants as variant', fn ($join) => $join->on('variant.id', 'consent.variant_id')->on('variant.tenant_id', 'consent.tenant_id'))
                    ->join('products as product', fn ($join) => $join->on('product.id', 'variant.product_id')->on('product.tenant_id', 'variant.tenant_id')->on('product.vendor_id', 'consent.vendor_id'))
                    ->whereColumn('consent.id', 'flash_sale_products.vendor_proposal_id')
                    ->whereColumn('consent.tenant_id', 'flash_sale_products.tenant_id')
                    ->whereColumn('consent.flash_sale_id', 'flash_sale_products.flash_sale_id')
                    ->whereColumn('consent.variant_id', 'flash_sale_products.variant_id')
                    ->whereColumn('consent.approved_enrollment_id', 'flash_sale_products.id')
                    ->where('consent.status', FlashSaleProposalStatus::APPROVED->value);
            });
        });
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
