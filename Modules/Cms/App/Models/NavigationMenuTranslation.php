<?php

declare(strict_types=1);

namespace Modules\Cms\App\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class NavigationMenuTranslation extends Model
{
    use Sluggable;

    public $timestamps = false;

    protected $table = 'navigation_menu_translations';

    protected $fillable = [
        'navigation_menu_id',
        'locale',
        'name',
        'slug',
    ];

    public function sluggable(): array
    {
        return ['slug' => [
            'source' => 'name',
            'method' => static fn (string $name): string => Str::slug($name) ?: 'menu',
            'maxLength' => 220,
            'unique' => false,
        ]];
    }
}
