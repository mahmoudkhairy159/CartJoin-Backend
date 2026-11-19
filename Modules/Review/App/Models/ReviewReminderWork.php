<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class ReviewReminderWork extends Model
{
    use BelongsToCurrentTenant;

    protected $table = 'review_reminder_work';

    protected $guarded = ['id'];

    protected $casts = ['available_at' => 'immutable_datetime', 'accepted_test_at' => 'immutable_datetime', 'in_app_available_at' => 'immutable_datetime', 'attempts' => 'integer'];

    protected static function booted(): void
    {
        self::updating(function (self $row): void {
            foreach (['tenant_id', 'request_id', 'channel'] as $field) {
                if ($row->isDirty($field)) {
                    throw new \DomainException('Reminder identity is immutable.');
                }
            }
        });
    }
}
