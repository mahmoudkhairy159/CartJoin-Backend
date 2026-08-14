<?php

declare(strict_types=1);

namespace Modules\User\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Auth\App\Enums\OtpPurpose;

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

    // SEC-006 — otp is now an HMAC, not the plaintext code, but is still
    // excluded from arrays/JSON as defense in depth.
    protected $hidden = ['otp'];

    protected $casts = [
        'purpose' => OtpPurpose::class,
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    protected $table = 'o_t_ps';

    public function user()
    {
        return $this->belongsTo(user::class, 'user_id');
    }
}
