<?php

declare(strict_types=1);

namespace Modules\Product\App\Models;

use Illuminate\Database\Eloquent\Model;

class AttributeTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'attribute_translations';

    protected $fillable = [
        'attribute_id',
        'locale',
        'name',
    ];
}
