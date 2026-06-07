<?php

namespace Modules\Tenant\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class TenantRoleTranslation extends Model
{
    use HasFactory;

    protected $table = 'tenant_role_translations';
    

    protected $fillable = [
        'tenant_role_id',
        'locale',
        'name',
        'description'
    ];



    public $timestamps = false;
}
