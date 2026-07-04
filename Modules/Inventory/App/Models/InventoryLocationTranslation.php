<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryLocationTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'inventory_location_translations';

    protected $fillable = ['name'];
}
