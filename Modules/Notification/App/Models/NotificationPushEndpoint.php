<?php

declare(strict_types=1);

namespace Modules\Notification\App\Models;

use Illuminate\Database\Eloquent\Model;

final class NotificationPushEndpoint extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token', 'token_hash'];

    protected $casts = [
        'token' => 'encrypted',
        'token_version' => 'integer',
        'recipient_id' => 'integer',
        'recipient_type' => 'integer',
        'customer_session_id' => 'integer',
        'expires_at' => 'immutable_datetime',
    ];
}
