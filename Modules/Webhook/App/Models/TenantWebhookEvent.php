<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

class TenantWebhookEvent extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = ['tenant_id', 'event_key', 'event_type', 'occurred_at', 'snapshot', 'published_at', 'snapshot_purged_at'];

    protected $hidden = ['snapshot'];

    protected $casts = [
        'snapshot' => 'encrypted:array',
        'occurred_at' => 'immutable_datetime',
        'published_at' => 'immutable_datetime',
    ];
}
