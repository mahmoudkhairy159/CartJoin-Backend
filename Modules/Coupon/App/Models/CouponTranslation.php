<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CouponTranslation extends Model
{
    use Sluggable;

    protected $table = 'coupon_translations';

    public $timestamps = false;

    protected $fillable = [
        'coupon_id',
        'locale',
        'name',
        'slug',
        'description',
    ];

    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => ['name', 'id'],
                'separator' => '-',
            ],
        ];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_id');
    }
}
