<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Enums;

enum ContactMessageStatus: int
{
    case NEW = 1;
    case IN_REVIEW = 2;
    case REPLIED = 3;
    case CLOSED = 4;

    public function label(): string
    {
        return match ($this) {
            self::NEW => __('contactmessage::app.contact-messages.status.new'),
            self::IN_REVIEW => __('contactmessage::app.contact-messages.status.in_review'),
            self::REPLIED => __('contactmessage::app.contact-messages.status.replied'),
            self::CLOSED => __('contactmessage::app.contact-messages.status.closed'),
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function labels(): array
    {
        return array_map(fn ($case) => $case->label(), self::cases());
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
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value'),
        );
    }

    public static function isValidValue(int|string $value): bool
    {
        return in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
