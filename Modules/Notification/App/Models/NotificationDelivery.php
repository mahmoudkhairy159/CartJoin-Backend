<?php

declare(strict_types=1);

namespace Modules\Notification\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Notification\App\Enums\NotificationDeliveryChannel;
use Modules\Notification\App\Enums\NotificationDeliveryStatus;
use Modules\Notification\App\Enums\NotificationUserType;

final class NotificationDelivery extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'tenant_id' => 'integer',
        'system_notification_id' => 'integer',
        'system_notification_user_id' => 'integer',
        'campaign_id' => 'integer',
        'recipient_id' => 'integer',
        'recipient_type' => NotificationUserType::class,
        'channel' => NotificationDeliveryChannel::class,
        'status' => NotificationDeliveryStatus::class,
        'attempt_count' => 'integer',
        'available_at' => 'immutable_datetime',
        'expires_at' => 'immutable_datetime',
        'claimed_at' => 'immutable_datetime',
        'accepted_at' => 'immutable_datetime',
    ];
}
