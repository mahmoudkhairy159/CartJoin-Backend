<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Enums;

enum TenantAdminExportJobStatus: int
{
    case QUEUED = 1;
    case PROCESSING = 2;
    case COMPLETED = 3;
    case FAILED = 4;
    case EXPIRED = 5;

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
        return str($this->name)->replace('_', ' ')->title()->toString();
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::COMPLETED, self::FAILED, self::EXPIRED], true);
    }
}
