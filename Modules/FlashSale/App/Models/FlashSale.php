<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Models;

use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\FlashSale\App\Filters\FlashSaleFilter;
use Modules\Tenant\App\Models\Tenant;

class FlashSale extends Model implements TranslatableContract
{
    use Filterable,
        HasFactory,
        Translatable,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'flash-sales';

    public $translatedAttributes = [
        'name',
        'slug',
        'description',
    ];

    protected $appends = ['image_url'];

    protected $table = 'flash_sales';

    protected $fillable = [
        'tenant_id',
        'status',
        'starts_at',
        'ends_at',
        'image',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(FlashSaleFilter::class);
    }

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(FlashSaleProduct::class, 'flash_sale_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(FlashSaleTranslation::class, 'flash_sale_id');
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
