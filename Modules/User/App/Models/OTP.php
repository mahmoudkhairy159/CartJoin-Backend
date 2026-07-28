<?php

declare(strict_types=1);

namespace Modules\User\App\Models;

use Illuminate\Database\Eloquent\Model;

class OTP extends Model
{
    protected $fillable = [
        'otp',
        'user_id',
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

    protected $table = 'o_t_ps';

    public function user()
    {
        return $this->belongsTo(user::class, 'user_id');
    }
}
