<?php

namespace Modules\Driver\App\Models;

use Illuminate\Database\Eloquent\Model;

class DriverAuthProvider extends Model
{
    protected $table = 'driver_auth_providers';

    protected $fillable = [
        'driver_id',
        'provider',
        'provider_id',
        'provider_email',
        'provider_token',
        'provider_avatar',
    ];
    protected $casts = [];
    public function driver()
    {
        return $this->belongsTo(Driver::class);
    }
}
