<?php

declare(strict_types=1);

namespace Modules\Settings\App\Models;

use Illuminate\Database\Eloquent\Model;

final class FeatureRelease extends Model
{
    protected $fillable = ['key', 'enabled', 'percentage', 'tenant_ids', 'owner', 'expires_at', 'managed', 'completed'];

    protected $casts = [
        'enabled' => 'boolean',
        'percentage' => 'integer',
        'tenant_ids' => 'array',
        'expires_at' => 'immutable_datetime',
        'managed' => 'boolean',
        'completed' => 'boolean',
        'quarantined_tenant_ids' => 'array',
    ];
}
