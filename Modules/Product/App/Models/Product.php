<?php

declare(strict_types=1);

namespace Modules\Product\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\Product\App\Contracts\VendorOfferVisibilityInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Enums\WeightUnit;
use Modules\Product\App\Filters\ProductFilter;
use Modules\Product\App\Models\Concerns\HasProductImageVariants;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;

class Product extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory,
        TracksUserActionsTrait,
        UploadFileTrait;
    use HasProductImageVariants;
    use Translatable {
        getTranslationsArray as private translatableFieldsArray;
    }

    public const FILES_DIRECTORY = 'products';

    public bool $deferQuotaWarning = false;

    protected $table = 'products';

    // The canonical slug is stored on products and used by storefront URLs.
    public $translatedAttributes = [
        'name',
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
        'is_returnable',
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
    ];

    protected $casts = [
        'image_variants' => 'array',
        'review_revision' => 'integer',
        'type' => ProductType::class,
        'status' => ProductStatus::class,
        'weight_unit' => WeightUnit::class,
        'sort_order' => 'integer',
        'is_featured' => 'boolean',
        // Owned by OrderReturn (053) — gates return eligibility per line.
        'is_returnable' => 'boolean',
        'weight' => 'decimal:3',
        'width' => 'decimal:3',
        'height' => 'decimal:3',
        'depth' => 'decimal:3',
        'published_at' => 'datetime',
    ];

    public function getFilesDirectory(): string
    {
        return self::FILES_DIRECTORY;
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(ProductFilter::class);
    }

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    /**
     * Storefront-visible products: ACTIVE, published, with at least one
     * active variant carrying a non-zero price (REQ-017 / product.md publishability).
     */
    public function scopePublished(Builder $query): Builder
    {
        if (app()->bound(VendorOfferVisibilityInterface::class)) {
            $query = app(VendorOfferVisibilityInterface::class)->apply($query);
        }

        return app(ContractCatalogInterface::class)
            ->browsing(app(CommercePolicyInterface::class)->scopePublicOffers($query))
            ->where('status', ProductStatus::ACTIVE->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->whereHas('variants', fn (Builder $q) => $q
                ->where('is_active', 1)
                ->where('price', '>', 0));
    }

    /**
     * Resolve whether this single product satisfies the publishability rules.
     */
    public function isPublishable(): bool
    {
        return $this->isCurrentlyPublished()
            && $this->variants->contains(fn ($v) => $v->is_active && $v->price > 0);
    }

    public function isCurrentlyPublished(): bool
    {
        return $this->status === ProductStatus::ACTIVE
            && $this->published_at !== null
            && $this->published_at->lessThanOrEqualTo(now());
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function getSlugAttribute(?string $slug): ?string
    {
        return $slug ?? $this->translateOrDefault()?->slug;
    }

    public function getTranslationsArray(): array
    {
        $translations = $this->translatableFieldsArray();

        foreach ($this->translations as $translation) {
            $translations[$translation->{$this->getLocaleKey()}]['slug'] = $translation->slug;
        }

        return $translations;
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'product_category', 'product_id', 'category_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'product_id')
            ->orderBy('sort_order', 'asc');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class, 'product_id')
            ->orderBy('sort_order', 'asc');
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
