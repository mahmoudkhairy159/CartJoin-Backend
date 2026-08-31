<?php

declare(strict_types=1);

namespace Modules\Product\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Product\App\Filters\ProductVariantFilter;
use Modules\Tenant\App\Models\Tenant;

class ProductVariant extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory,
        Translatable;

    public const FILES_DIRECTORY = 'product-variants';

    protected $table = 'product_variants';

    /**
     * Fields served via the Astrotomic Translatable relation.
     * `name` (and optional `description`) are localized per tenant locale.
     */
    public $translatedAttributes = [
        'name',
        'description',
    ];

    public $translationModel = ProductVariantTranslation::class;

    /**
     * The translations table uses `variant_id`, not Astrotomic's default
     * `<model>_id` (`product_variant_id`). Without this override every
     * translation insert (including the observer's default-variant creation)
     * fails with "Unknown column 'product_variant_id'".
     */
    public $translationForeignKey = 'variant_id';

    protected $fillable = [
        'product_id',
        'tenant_id',
        'sku',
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

    /**
     * Optional variant-specific image (overrides the product default image).
     */
    public function image(): BelongsTo
    {
        return $this->belongsTo(ProductImage::class, 'image_id');
    }

    /**
     * The attribute values that define this variant
     * (e.g. Size=M, Color=Red) via the product_variant_attributes pivot.
     */
    public function attributeValues(): BelongsToMany
    {
        return $this->belongsToMany(
            AttributeValue::class,
            'product_variant_attributes',
            'variant_id',
            'attribute_value_id'
        );
    }

    public function translations(): HasMany
    {
        return $this->hasMany(ProductVariantTranslation::class, 'variant_id');
    }
}
