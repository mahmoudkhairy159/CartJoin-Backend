<?php

declare(strict_types=1);

namespace Modules\Review\App\Support;

final class ReviewReminderMode
{
    public const TEST = 2;

    public const INBOX = 3;

    public static function active(): ?int
    {
        if (app()->environment(['local', 'testing'])) {
            return config('review.reminders_enabled', false) ? self::TEST : null;
        }

        return config('review.inbox_invitations_enabled', false) ? self::INBOX : null;
    }
}
