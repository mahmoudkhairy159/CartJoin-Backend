<?php

declare(strict_types=1);

namespace Modules\Review\App\Enums;

enum ReviewReminderReason: int
{
    use ReminderEnumHelpers;

    case DISABLED = 1;
    case STORE_INACTIVE = 2;
    case ORDER_NOT_DELIVERED = 3;
    case TEST_SOURCE = 4;
    case RECIPIENT_CHANGED = 5;
    case ACCOUNT_INELIGIBLE = 6;
    case RELATIONSHIP_INELIGIBLE = 7;
    case ALREADY_REVIEWED = 8;
    case FEATURE_DISABLED = 9;
    case CONSENT_MISSING = 10;
    case NOTICE_CHANGED = 11;
    case CONTACT_UNVERIFIED = 12;
    case CONTACT_CHANGED = 13;
    case TRANSPORT_UNAVAILABLE = 14;
    case ATTEMPT_FAILED = 15;
    case DEADLINE = 16;
}
