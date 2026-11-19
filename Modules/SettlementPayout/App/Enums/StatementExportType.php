<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

use App\Enums\Tenancy\Surface;

enum StatementExportType: int
{
    case COMMISSION = 1;
    case SETTLEMENT = 2;

    public function resource(): string
    {
        return match ($this) {
            self::COMMISSION => 'commissions',
            self::SETTLEMENT => 'settlements',
        };
    }

    public function permission(string $guard): string
    {
        return match ($this) {
            self::COMMISSION => $guard === 'admin-api' ? 'commission.report' : 'commission.show',
            self::SETTLEMENT => match ($guard) {
                'admin-api' => 'settlements.show-all',
                'tenant-api' => 'settlements.export',
                'vendor-api' => 'settlements.show',
            },
        };
    }

    public static function surface(string $guard): Surface
    {
        return match ($guard) {
            'admin-api' => Surface::PLATFORM_ADMIN,
            'tenant-api' => Surface::TENANT_ADMIN,
            'vendor-api' => Surface::VENDOR_ADMIN,
        };
    }

    public static function guard(Surface $surface): string
    {
        return match ($surface) {
            Surface::PLATFORM_ADMIN => 'admin-api',
            Surface::TENANT_ADMIN => 'tenant-api',
            Surface::VENDOR_ADMIN => 'vendor-api',
            default => throw new \LogicException('Invalid statement export actor.'),
        };
    }
}
