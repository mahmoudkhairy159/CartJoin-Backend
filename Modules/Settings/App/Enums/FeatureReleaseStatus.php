<?php

declare(strict_types=1);

namespace Modules\Settings\App\Enums;

enum FeatureReleaseStatus: int
{
    case DRAFT = 1;
    case PENDING_APPROVAL = 2;
    case SCHEDULED = 3;
    case ROLLING_OUT = 4;
    case PAUSED = 5;
    case COMPLETED = 6;
    case ROLLED_BACK = 7;

    public function key(): string
    {
        return strtolower($this->name);
    }

    public function terminal(): bool
    {
        return in_array($this, [self::COMPLETED, self::ROLLED_BACK], true);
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
        return array_combine(self::getValues(), self::getNames());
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
        return __('settings::feature_releases.status.'.$this->key());
    }
}
