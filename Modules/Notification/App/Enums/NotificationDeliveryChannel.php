<?php

declare(strict_types=1);

namespace Modules\Notification\App\Enums;

enum NotificationDeliveryChannel: int
{
    case DATABASE = 1;
    case EMAIL = 2;
    case SMS = 3;
    case FCM = 4;

    public static function named(string $channel): ?self
    {
        return match ($channel) {
            'database' => self::DATABASE,
            'email' => self::EMAIL,
            'sms' => self::SMS,
            'fcm' => self::FCM,
            default => null,
        };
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
