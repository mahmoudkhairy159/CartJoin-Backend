<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Models;

use Illuminate\Database\Eloquent\Model;

class VendorTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'vendor_translations';

    protected $fillable = [
        'vendor_id',
        'locale',
        'name',
        'description',
    ];
}
