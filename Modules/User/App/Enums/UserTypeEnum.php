<?php

namespace Modules\User\App\Enums;

enum UserTypeEnum: int
{
    // General
    case Employee = 1;

    case Student = 2;

    case Parent = 3;



    /**
     * Get all enum values as an array.
     *
     * @return array
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all enum names as an array.
     *
     * @return array
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * Get all enum cases as [name => value] pairs.
     *
     * @return array
     */
    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
        );
    }

    /**
     * Check if a value is a valid NotificationTypeEnum value.
     *
     * @param string $value
     * @return bool
     */
    public static function isValidValue(string $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid NotificationTypeEnum name.
     *
     * @param string $name
     * @return bool
     */
    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    /**
     * Get a human-readable label for the user activity event.
     *
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Employee => 'Employee',
            self::Student => 'Student',
            self::Parent => 'Parent',
        };
    }

    /**
     * Get all available user activity event types (values).
     *
     * @return array
     */
    public static function getAvailableTypes(): array
    {
        return self::getValues();
    }


}
