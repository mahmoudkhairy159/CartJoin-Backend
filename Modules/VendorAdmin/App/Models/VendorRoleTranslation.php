<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VendorRoleTranslation extends Model
{
    use HasFactory;

    protected $table = 'vendor_role_translations';

    protected $fillable = [
        'vendor_role_id',
        'locale',
        'name',
        'description',
    ];

    public $timestamps = false;
}
