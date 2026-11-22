<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Support;

final class TenantSupportAvailability
{
    public static function enabled(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('tenant.support_sessions_enabled');
    }
}
