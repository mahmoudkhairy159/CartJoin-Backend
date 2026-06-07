<?php

namespace Modules\Tenant\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantAdminNotificationSetting extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'app_updates',
        'tenant_admin_id',
    ];

    protected $casts = [];
    /**
     * Get the tenant admin that owns the TenantAdminNotificationSetting
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function tenantAdmin(): BelongsTo
    {
        return $this->belongsTo(TenantAdmin::class, 'tenant_admin_id');
    }
}