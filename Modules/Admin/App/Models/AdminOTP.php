<?php

declare(strict_types=1);

namespace Modules\Admin\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AdminOTP extends Model
{
    use HasFactory;

    protected $table = 'admin_o_t_ps';

    protected $fillable = [
        'otp', 'admin_id', 'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }
}
