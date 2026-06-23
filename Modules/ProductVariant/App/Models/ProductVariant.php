<?php

declare(strict_types=1);

namespace Modules\ProductVariant\App\Models;

use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Product\App\Models\AttributeValue;
use Modules\Product\App\Models\Product;
use Modules\ProductVariant\App\Filters\ProductVariantFilter;
use Modules\Tenant\App\Models\Tenant;

class ProductVariant extends Model
{
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'product_variants';

    protected $fillable = [
        'product_id',
        'tenant_id',
        'sku',
        'name',
        'price',
        'compare_at_price',
        'cost_price',
        'weight',
        'image_id',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'compare_at_price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'weight' => 'decimal:3',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ProductVariantFilter::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function attributeValues(): BelongsToMany
    {
        return $this->belongsToMany(
            AttributeValue::class,
            'product_variant_attributes',
            'variant_id',
            'attribute_value_id'
        );
    }
}
