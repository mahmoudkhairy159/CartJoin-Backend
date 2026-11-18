<?php

declare(strict_types=1);

namespace Modules\Notification\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'system_notification_translations';

    protected $fillable = [
        'system_notification_id',
        'locale',
        'title',
        'message',
    ];

    /**
     * Get the notification that owns this translation
     */
    public function notification(): BelongsTo
    {
        return $this->belongsTo(Notification::class, 'system_notification_id');
    }
}
