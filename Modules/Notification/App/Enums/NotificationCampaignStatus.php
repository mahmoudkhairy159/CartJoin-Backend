<?php

declare(strict_types=1);

namespace Modules\Notification\App\Enums;

enum NotificationCampaignStatus: int
{
    case DRAFT = 1;
    case SCHEDULED = 2;
    case PROCESSING = 3;
    case CANCELLED = 4;
    case COMPLETED = 5;
    case PARTIAL = 6;
    case FAILED = 7;

    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    public static function toArray(): array
    {
        return array_combine(self::getNames(), self::getValues());
    }

    public static function isValidValue(int $value): bool
    {
        return self::tryFrom($value) !== null;
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public function label(): string
    {
        return strtolower($this->name);
    }
}
