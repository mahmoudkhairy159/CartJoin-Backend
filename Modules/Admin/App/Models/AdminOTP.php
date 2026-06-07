<?php

namespace Modules\Admin\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AdminOTP extends Model
{
    use HasFactory;

    protected  $table ='admin_o_t_ps';
    protected $fillable = [
        'otp', 'admin_id', 'expires_at'
    ];
    protected $casts = [
        'expires_at' => 'datetime',
    ];
    public function admin()
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

}
