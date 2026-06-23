<?php

declare(strict_types=1);

namespace Modules\Cms\App\Models;

use Illuminate\Database\Eloquent\Model;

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
}
