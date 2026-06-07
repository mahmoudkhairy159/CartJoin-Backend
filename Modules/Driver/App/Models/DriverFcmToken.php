<?php

namespace Modules\Driver\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DriverFcmToken extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'driver_id',
        'token',
        'device_id',
        'device_type',
        'device_name',
        'app_version',
        'is_active',
        'last_used_at',
        'expires_at',
    ];

    protected $table = 'driver_fcm_tokens';

    protected $casts = [
        'is_active' => 'boolean',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',


    ];

    public function driver()
    {
        return $this->belongsTo(Driver::class);
    }

    /**
     * Scope for active tokens
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Mark token as active
     */
    public function activate(): bool
    {
        return $this->update([
            'is_active' => true,
            'last_used_at' => now(),
        ]);
    }

    /**
     * Mark token as inactive
     */
    public function deactivate(): bool
    {
        return $this->update(['is_active' => false]);
    }
}
