<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Enums;

enum MediaStatus: int
{
    case PENDING = 1;
    case READY = 2;
    case FAILED = 3;
    case QUARANTINED = 4;

    public static function getValues(): array { return array_column(self::cases(), 'value'); }
    public static function getNames(): array { return array_column(self::cases(), 'name'); }
    public static function toArray(): array { return array_combine(self::getNames(), self::getValues()); }
    public static function isValidValue(int $value): bool { return self::tryFrom($value) !== null; }
    public static function isValidName(string $name): bool { return in_array($name, self::getNames(), true); }
    public function label(): string { return ucfirst(strtolower($this->name)); }
}
