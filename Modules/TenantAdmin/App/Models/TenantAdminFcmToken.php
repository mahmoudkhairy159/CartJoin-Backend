<?php

namespace Modules\TenantAdmin\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TenantAdminFcmToken extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'tenant_admin_id',
        'token',
        'device_id',
        'device_type',
        'device_name',
        'app_version',
        'is_active',
        'last_used_at',
        'expires_at',
    ];

    protected $table = 'tenant_admin_fcm_tokens';

    protected $casts = [
        'is_active' => 'boolean',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',

    ];

    public function tenantAdmin()
    {
        return $this->belongsTo(TenantAdmin::class);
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
