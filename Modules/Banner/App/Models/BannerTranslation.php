<?php

declare(strict_types=1);

namespace Modules\Banner\App\Models;

use Illuminate\Database\Eloquent\Model;

class BannerTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'banner_translations';

    protected $fillable = [
        'banner_id',
        'locale',
        'title',
        'slug',
        'subtitle',
        'description',
    ];
}
