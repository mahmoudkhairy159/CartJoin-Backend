<?php

declare(strict_types=1);

namespace Modules\Product\App\Models;

use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Product\App\Filters\ProductImageFilter;
use Modules\Product\App\Models\Concerns\HasProductImageVariants;

class ProductImage extends Model
{
    use Filterable,
        HasFactory,
        HasProductImageVariants,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'product-images';

    protected $table = 'product_images';

    protected $fillable = [
        'product_id',
        'variant_id',
        'path',
        'alt_text',
        'sort_order',
        'is_primary',
    ];

    protected $casts = [
        'image_variants' => 'array',
        'sort_order' => 'integer',
        'is_primary' => 'boolean',
    ];

    protected $appends = ['url'];

    public function getFilesDirectory(): string
    {
        return self::FILES_DIRECTORY;
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(ProductImageFilter::class);
    }

    protected function getUrlAttribute()
    {
        return $this->path ? $this->getFileUrl($this->path) : null;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
