<?php

declare(strict_types=1);

namespace Modules\Review\App\Enums;

enum ReviewModerationAction: int
{
    case Approve = 1;
    case Reject = 2;
    case PlatformHide = 3;
    case PlatformRestore = 4;
    case AuthorEdit = 5;
    case AuthorUpload = 6;
    case AuthorDelete = 7;
    case AuthorRemoveImage = 8;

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

    public static function isValidValue(int|string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_INT) !== false && self::tryFrom((int) $value) !== null;
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Approve => 'approve',
            self::Reject => 'reject',
            self::PlatformHide => 'platform_hide',
            self::PlatformRestore => 'platform_restore',
            self::AuthorEdit => 'author_edit',
            self::AuthorUpload => 'author_upload',
            self::AuthorDelete => 'author_delete',
            self::AuthorRemoveImage => 'author_remove_image',
        };
    }
}
