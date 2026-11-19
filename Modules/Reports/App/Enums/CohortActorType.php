<?php

declare(strict_types=1);

namespace Modules\Reports\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum CohortActorType: int
{
    use IntegerEnumNames;
    case ADMIN = 1;
    case TENANT = 2;
    case VENDOR = 3;

    public static function fromGuard(string $guard): self
    {
        return match ($guard) {
            'admin-api' => self::ADMIN,'tenant-api' => self::TENANT,'vendor-api' => self::VENDOR,default => throw new \ValueError('Unsupported cohort actor guard.')
        };
    }

    public function guard(): string
    {
        return match ($this) {
            self::ADMIN => 'admin-api',self::TENANT => 'tenant-api',self::VENDOR => 'vendor-api'
        };
    }
}
