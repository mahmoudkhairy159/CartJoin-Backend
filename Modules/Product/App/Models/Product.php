<?php

declare(strict_types=1);

namespace Modules\Product\App\Models;

use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Category\App\Models\Category;
use Modules\Product\App\Filters\ProductFilter;
use Modules\Tenant\App\Models\Tenant;

class Product extends Model implements TranslatableContract
{
    use Filterable,
        HasFactory,
        Translatable,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'products';

    protected $table = 'products';

    public $translatedAttributes = [
        'name',
        'slug',
        'description',
        'short_description',
        'meta_title',
        'meta_description',
    ];

    protected $appends = ['image_url'];

    protected $fillable = [
        'tenant_id',
        'vendor_id',
        'brand_id',
        'type',
        'status',
        'sku',
        'slug',
        'image',
        'sort_order',
        'is_featured',
        'weight',
        'weight_unit',
        'width',
        'height',
        'depth',
        'dimension_unit',
        'tax_class_id',
        'meta_title',
        'meta_description',
        'published_at',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_featured' => 'boolean',
        'weight' => 'decimal:3',
        'width' => 'decimal:3',
        'height' => 'decimal:3',
        'depth' => 'decimal:3',
        'published_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ProductFilter::class);
    }

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'product_category', 'product_id', 'category_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'product_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(ProductTranslation::class, 'product_id');
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function updatedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
