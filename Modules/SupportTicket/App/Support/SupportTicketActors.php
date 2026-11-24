<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Support;

use Illuminate\Database\Eloquent\Model;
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

    public static function assignee(?string $type, int $id, ?int $tenantId): ?Model
    {
        if ($type === 'admin') {
            return Admin::query()->with('role')->where('is_active', 1)->where('blocked', 0)->find($id);
        }

        if ($type === 'tenant_admin' && $tenantId !== null) {
            return TenantAdmin::query()->with('role')->eligible()->where('tenant_id', $tenantId)
                ->whereHas('role', fn ($query) => $query->where('tenant_id', $tenantId))
                ->where('branch_access_restricted', 0)->find($id);
        }

        return null;
    }
}
