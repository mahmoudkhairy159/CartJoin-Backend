<?php

namespace Modules\Driver\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverSession extends Model
{
    protected $table = 'driver_sessions';

    protected $fillable = [
        'driver_id',
        'token_version',
        'device_id',
        'ip_address',
        'last_used_at',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
    ];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
