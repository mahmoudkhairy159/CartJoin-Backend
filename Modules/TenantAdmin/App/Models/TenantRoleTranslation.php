<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TenantRoleTranslation extends Model
{
    use HasFactory;

    protected $table = 'tenant_role_translations';

    protected $fillable = [
        'tenant_role_id',
        'locale',
        'name',
        'description',
    ];

    public $timestamps = false;
}
