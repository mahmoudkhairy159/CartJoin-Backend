<?php

namespace Modules\Driver\App\Models;

use Illuminate\Database\Eloquent\Model;

class DriverOTP extends Model
{
    protected $fillable = [
        'otp',
        'driver_id',
        'purpose',
        'target_phone',
        'attempts',
        'max_attempts',
        'expires_at',
        'consumed_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    protected $table = 'driver_o_t_ps';

    public function driver()
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }
}
