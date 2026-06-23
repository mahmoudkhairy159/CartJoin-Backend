<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Product\App\Models\Product;

class CouponProduct extends Model
{
    protected $table = 'coupon_products';

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = ['coupon_id', 'product_id'];

    protected $fillable = [
        'coupon_id',
        'product_id',
    ];

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
