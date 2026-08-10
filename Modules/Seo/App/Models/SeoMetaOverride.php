<?php

declare(strict_types=1);

namespace Modules\Seo\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Filters\SeoMetaOverrideFilter;
use Modules\Tenant\App\Models\Tenant;

class SeoMetaOverride extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'seo';

    protected $table = 'seo_meta_overrides';

    protected $fillable = [
        'tenant_id',
        'entity_type',
        'entity_id',
        'title',
        'description',
        'keywords',
        'og_image',
        'canonical_url',
        'noindex',
    ];

    protected $casts = [
        'entity_type' => SeoEntityType::class,
    ];

    protected $appends = ['og_image_url'];

    public function modelFilter(): string
    {
        return $this->provideFilter(SeoMetaOverrideFilter::class);
    }

    protected function getOgImageUrlAttribute()
    {
        return $this->og_image ? $this->getFileUrl($this->og_image) : null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
