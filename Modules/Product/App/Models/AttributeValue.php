<?php

declare(strict_types=1);

namespace Modules\Product\App\Models;

use Illuminate\Database\Eloquent\Model;

class AttributeValue extends Model
{
    public $timestamps = false;

    protected $table = 'attribute_values';

    protected $fillable = [
        'attribute_id',
        'label',
        'value',
        'color_hex',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];
}
