<?php

declare(strict_types=1);

namespace Modules\Cms\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CmsPageTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'cms_page_translations';

    protected $fillable = [
        'cms_page_id',
        'locale',
        'title',
        'slug',
        'content',
        'meta_title',
        'meta_description',
    ];

    protected static function booted(): void
    {
        // An edit can add a locale to a page created before that locale was enabled.
        static::creating(function (self $translation): void {
            if ($translation->slug === null) {
                $base = rtrim(substr(Str::slug($translation->title), 0, 220), '-') ?: 'page';
                $translation->slug = $base.'-'.Str::lower((string) Str::ulid());
            }
        });
    }
}
