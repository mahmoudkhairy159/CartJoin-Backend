<?php

declare(strict_types=1);

namespace Modules\Cms\App\Models;

use Illuminate\Database\Eloquent\Model;

class NavigationMenuTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'navigation_menu_translations';

    protected $fillable = [
        'navigation_menu_id',
        'locale',
        'name',
        'slug',
    ];
}
