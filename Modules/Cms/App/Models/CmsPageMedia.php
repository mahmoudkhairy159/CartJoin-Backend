<?php

declare(strict_types=1);

namespace Modules\Cms\App\Models;

use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Cms\App\Filters\CmsPageMediaFilter;

class CmsPageMedia extends Model
{
    use Filterable,
        HasFactory,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'cms-page-media';

    protected $table = 'cms_page_media';

    protected $fillable = [
        'cms_page_id',
        'disk',
        'path',
        'file_name',
        'mime_type',
        'size',
        'alt_text',
        'sort_order',
    ];

    protected $casts = [
        'size' => 'integer',
        'sort_order' => 'integer',
    ];

    protected $appends = ['url'];

    public function modelFilter(): string
    {
        return $this->provideFilter(CmsPageMediaFilter::class);
    }

    protected function getUrlAttribute()
    {
        return $this->path ? $this->getFileUrl($this->path) : null;
    }

    public function cmsPage(): BelongsTo
    {
        return $this->belongsTo(CmsPage::class, 'cms_page_id');
    }
}
