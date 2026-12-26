<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Support;

use Modules\Admin\App\Models\Admin;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

final class SupportTicketActors
{
    public static function type(?string $class): ?string
    {
        return match ($class) {
            Admin::class, 'admin', 'Admin' => 'admin',
            TenantAdmin::class, 'tenant_admin', 'TenantAdmin' => 'tenant_admin',
            User::class, 'user', 'User' => 'user',
            default => null,
        };
    }
}
