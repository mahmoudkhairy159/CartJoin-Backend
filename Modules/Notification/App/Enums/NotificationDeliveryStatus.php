<?php

declare(strict_types=1);

namespace Modules\Notification\App\Enums;

enum NotificationDeliveryStatus: int
{
    case PENDING = 1;
    case PROCESSING = 2;
    case ACCEPTED = 3;
    case RETRY = 4;
    case FAILED = 5;
    case SUPPRESSED = 6;
    case UNKNOWN = 7;
    case CANCELLED = 8;
    case PARTIAL = 9;
    case ACCEPTED_TEST = 10;

    public static function openValues(): array
    {
        return [self::PENDING->value, self::PROCESSING->value, self::RETRY->value];
    }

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
