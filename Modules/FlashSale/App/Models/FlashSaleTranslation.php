<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Models;

use Illuminate\Database\Eloquent\Model;

class FlashSaleTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'flash_sale_translations';

    protected $fillable = [
        'flash_sale_id',
        'locale',
        'name',
        'slug',
        'description',
    ];
}
