<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantOTP extends Model
{
    protected $table = 'tenant_admin_o_t_ps';

    protected $fillable = [
        'otp',
        'admin_id',
        'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',

    ];

    public function admin()
    {
        return $this->belongsTo(TenantAdmin::class, 'admin_id');
    }
}
