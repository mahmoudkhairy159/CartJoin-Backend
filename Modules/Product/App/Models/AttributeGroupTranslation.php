<?php

declare(strict_types=1);

namespace Modules\Product\App\Models;

use Illuminate\Database\Eloquent\Model;

class AttributeGroupTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'attribute_group_translations';

    protected $fillable = [
        'attribute_group_id',
        'locale',
        'name',
    ];
}
