<?php

declare(strict_types=1);

namespace Modules\Product\App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductVariantTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'product_variant_translations';

    protected $fillable = [
        'variant_id',
        'locale',
        'name',
        'description',
    ];
}
