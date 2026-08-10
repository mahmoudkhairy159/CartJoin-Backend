<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Support\Facades\Auth;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;

final readonly class CentralTenantService
{
    public function __construct(
        private TenantContextInterface $context,
        private AuditLogServiceInterface $auditLog,
    ) {}

    public function forTenant(int $tenantId, callable $callback, ?string $reason = null): mixed
    {
        $tenant = $this->context->resolve($tenantId, Surface::PLATFORM_ADMIN);
        $actor = Auth::guard('admin-api')->user();

        if ($actor === null || ! $actor->hasPermission('tenants.act-as')) {
            abort(403);
        }

        $this->auditLog->record('tenancy.act-as-started', $tenant, [
            'tenant_id' => $tenantId,
            'reason' => $reason,
            'guard' => 'admin-api',
        ], $actor);

        try {
            return $this->context->run(
                $tenant,
                Surface::PLATFORM_ADMIN,
                Origin::EXPLICIT_ADMIN_ACT_AS,
                $callback,
            );
        } finally {
            $this->auditLog->record('tenancy.act-as-ended', $tenant, [
                'tenant_id' => $tenantId,
                'reason' => $reason,
                'guard' => 'admin-api',
            ], $actor);
        }
    }

    public function withoutTenancy(callable $callback, ?string $reason = null): mixed
    {
        $actor = Auth::guard('admin-api')->user();

        if ($actor === null || ! $actor->hasPermission('tenants.cross-tenant')) {
            abort(403);
        }

        $this->auditLog->record('tenancy.central-access-started', $actor, [
            'reason' => $reason,
            'guard' => 'admin-api',
        ], $actor);

        try {
            return $this->context->central($callback);
        } finally {
            $this->auditLog->record('tenancy.central-access-ended', $actor, [
                'reason' => $reason,
                'guard' => 'admin-api',
            ], $actor);
        }
    }
}
