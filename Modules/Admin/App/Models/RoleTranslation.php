<?php

namespace Modules\Admin\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class RoleTranslation extends Model
{
    use HasFactory;
    protected $fillable = [
        'name',
        'description',
    ];
    protected $table = 'role_translations';

    public $timestamps = false;
}