<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Modules\Shipping\App\Enums\ShipmentDeliveryExceptionState;

final class ShipmentDeliveryException extends Model
{
    use BelongsToCurrentTenant;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $casts = [
        'state' => ShipmentDeliveryExceptionState::class,
        'occurred_at' => 'immutable_datetime',
        'acknowledged_at' => 'immutable_datetime',
        'cleared_at' => 'immutable_datetime',
        'review_due_at' => 'immutable_datetime',
        'next_attempt_at' => 'immutable_datetime',
        'resolved_at' => 'immutable_datetime',
    ];
}
