<?php

declare(strict_types=1);

namespace Modules\Cms\App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentBlockTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'content_block_translations';

    protected $fillable = [
        'content_block_id',
        'locale',
        'content',
        'title',
        'body',
        'image_alt',
        'cta_label',
    ];
}
