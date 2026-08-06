<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Models;

use Illuminate\Database\Eloquent\Model;

class DashboardWidgetSnapshot extends Model
{
    protected $fillable = [
        'tenant_id', 'actor_id', 'vendor_id', 'guard', 'widget_key', 'period',
        'currency_id', 'payload', 'generated_at', 'expires_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'generated_at' => 'datetime',
        'expires_at' => 'datetime',
    ];
}
