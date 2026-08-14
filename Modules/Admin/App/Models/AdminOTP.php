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
        'otp', 'admin_id', 'attempts', 'max_attempts', 'expires_at',
    ];

    // SEC-006 — otp is now an HMAC, not the plaintext code, but is still
    // excluded from arrays/JSON as defense in depth.
    protected $hidden = ['otp'];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }
}
