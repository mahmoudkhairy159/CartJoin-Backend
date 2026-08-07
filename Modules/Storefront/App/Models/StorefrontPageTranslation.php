<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Models;

use Illuminate\Database\Eloquent\Model;

class StorefrontPageTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'storefront_page_translations';

    protected $fillable = [
        'storefront_page_id',
        'locale',
        'title',
        'content',
        'meta_title',
        'meta_description',
    ];
}
