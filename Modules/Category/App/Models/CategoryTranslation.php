<?php

declare(strict_types=1);

namespace Modules\Category\App\Models;

use Illuminate\Database\Eloquent\Model;

class CategoryTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'category_translations';

    protected $fillable = [
        'category_id',
        'locale',
        'name',
        'slug',
        'meta_title',
        'meta_description',
        'description',
    ];
}
