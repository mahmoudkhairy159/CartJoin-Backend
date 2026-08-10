<?php

declare(strict_types=1);

namespace Modules\Banner\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Filters\BannerFilter;
use Modules\Tenant\App\Models\Tenant;

class Banner extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'banners';

    public $translatedAttributes = [
        'title',
        'slug',
        'subtitle',
        'description',
    ];

    protected $appends = [
        'image_url',
        'mobile_image_url',
    ];

    protected $table = 'banners';

    protected $fillable = [
        'tenant_id',
        'image',
        'mobile_image',
        'link_url',
        'link_target',
        'placement',
        'sort_order',
        'is_active',
        'starts_at',
        'ends_at',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'placement' => BannerPlacement::class,
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(BannerFilter::class);
    }

    /**
     * Upload path used by CustomBaseRepository for image/mobile_image uploads.
     */
    public function getFilesDirectory(): string
    {
        return self::FILES_DIRECTORY;
    }

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    protected function getMobileImageUrlAttribute()
    {
        return $this->mobile_image ? $this->getFileUrl($this->mobile_image) : null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(BannerTranslation::class, 'banner_id');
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
