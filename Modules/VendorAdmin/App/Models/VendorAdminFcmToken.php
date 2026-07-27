<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorAdminFcmToken extends Model
{
    use HasFactory;

    protected $table = 'vendor_admin_fcm_tokens';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'vendor_admin_id',
        'token',
        'device_id',
        'device_type',
        'device_name',
        'app_version',
        'is_active',
        'last_used_at',
        'expires_at',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function vendorAdmin(): BelongsTo
    {
        return $this->belongsTo(VendorAdmin::class);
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
