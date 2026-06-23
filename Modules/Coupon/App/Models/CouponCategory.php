<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Category\App\Models\Category;

class CouponCategory extends Model
{
    protected $table = 'coupon_categories';

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = ['coupon_id', 'category_id'];

    protected $fillable = [
        'coupon_id',
        'category_id',
    ];

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
}
