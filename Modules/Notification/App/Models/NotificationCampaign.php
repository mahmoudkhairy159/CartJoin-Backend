<?php

declare(strict_types=1);

namespace Modules\Notification\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Notification\App\Enums\NotificationCampaignStatus as Status;

final class NotificationCampaign extends Model
{
    public const OPERATIONAL = 1;
    public const OFFERS = 2;

    public const ALL = 1;
    public const SELECTED = 2;
    public const SEGMENT = 3;

    protected $guarded = ['id'];

    protected $casts = [
        'status' => Status::class,
        'user_ids' => 'array',
        'segment' => 'array',
        'channels' => 'array',
        'copy' => 'array',
        'data' => 'array',
        'scheduled_at' => 'immutable_datetime',
        'started_at' => 'immutable_datetime',
        'audience_completed_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
        'cancelled_at' => 'immutable_datetime',
    ];
}
