<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class FlashSaleTranslation extends Model
{
    use Sluggable;

    public $timestamps = false;

    protected $table = 'flash_sale_translations';

    protected $fillable = [
        'flash_sale_id',
        'locale',
        'name',
        'slug',
        'description',
    ];

    public function sluggable(): array
    {
        return ['slug' => [
            'source' => 'name',
            'method' => static fn (string $name): string => Str::slug($name) ?: 'flash-sale',
            'maxLength' => 220,
            'unique' => false,
        ]];
    }
}
