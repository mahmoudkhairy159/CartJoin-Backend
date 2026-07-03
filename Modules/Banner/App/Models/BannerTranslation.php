<?php

declare(strict_types=1);

namespace Modules\Banner\App\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BannerTranslation extends Model
{
    use Sluggable;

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

    /**
     * Auto-generate the per-locale slug from the title.
     */
    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => 'title',
            ],
        ];
    }

    public function banner(): BelongsTo
    {
        return $this->belongsTo(Banner::class, 'banner_id');
    }
}
