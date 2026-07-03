<?php

declare(strict_types=1);

namespace Modules\Brand\App\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrandTranslation extends Model
{
    use Sluggable;

    protected $table = 'brand_translations';

    public $timestamps = false;

    protected $fillable = [
        'brand_id',
        'locale',
        'name',
        'slug',
        'description',
    ];

    /**
     * Auto-generate a unique slug from the brand name.
     */
    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => ['name', 'id'],
                'separator' => '-',
            ],
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }
}
