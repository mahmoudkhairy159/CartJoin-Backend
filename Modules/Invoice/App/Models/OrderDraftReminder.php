<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class OrderDraftReminder extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'order_draft_id', 'scheduled_for', 'sent_at', 'suppressed_at'];

    protected $casts = [
        'scheduled_for' => 'immutable_datetime',
        'sent_at' => 'immutable_datetime',
        'suppressed_at' => 'immutable_datetime',
    ];
}
